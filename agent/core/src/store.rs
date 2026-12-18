//! Local database (decision 99): the shop's orders as the dashboard shows them, kept in
//! SQLite next to the config. The dashboard and the counter window read from here, online
//! or not; `sync` keeps it in step with the server.
//!
//! Changes the shop makes without internet (decision 100) wait in `outbox` until the agent
//! can send them. `orders.doc` always stays the server's version; the waiting changes are
//! laid over it when read, so a pull never hides them and a change the server turns down
//! simply disappears from view.

use rand::Rng;
use rusqlite::{params, Connection, OptionalExtension};
use serde_json::{json, Value};
use std::collections::HashMap;
use std::path::Path;
use std::sync::Mutex;

/// Order statuses the order board shows (OrderStatus::open() on the server).
pub const OPEN_STATUSES: [&str; 6] = ["received", "processing", "review", "needs_customer", "printing", "ready"];

/// Status changes the shop can make offline (OrderStatusActions::OFFLINE on the server).
pub const OFFLINE_ACTIONS: [&str; 4] = ["problem", "ready", "delivered", "cancel"];

pub struct Store {
    conn: Mutex<Connection>,
}

/// One change waiting to be sent: exactly the body the server's `sync/actions` takes.
#[derive(Debug, Clone)]
pub struct Queued {
    pub client_ref: String,
    pub body: Value,
}

impl Store {
    pub fn open(dir: &Path) -> rusqlite::Result<Store> {
        std::fs::create_dir_all(dir).map_err(|e| rusqlite::Error::InvalidPath(dir.join(e.to_string())))?;
        Self::with(Connection::open(dir.join("local.db"))?)
    }

    pub fn in_memory() -> rusqlite::Result<Store> {
        Self::with(Connection::open_in_memory()?)
    }

    fn with(conn: Connection) -> rusqlite::Result<Store> {
        conn.execute_batch(
            "PRAGMA journal_mode = WAL;
             PRAGMA synchronous = NORMAL;
             CREATE TABLE IF NOT EXISTS orders (
                 id INTEGER PRIMARY KEY,
                 sync_seq INTEGER NOT NULL,
                 status TEXT NOT NULL,
                 token_no INTEGER,
                 created_at TEXT,
                 doc TEXT NOT NULL
             );
             CREATE INDEX IF NOT EXISTS orders_status ON orders (status);
             CREATE TABLE IF NOT EXISTS meta (key TEXT PRIMARY KEY, value TEXT NOT NULL);
             CREATE TABLE IF NOT EXISTS outbox (
                 seq INTEGER PRIMARY KEY AUTOINCREMENT,
                 client_ref TEXT NOT NULL UNIQUE,
                 order_id INTEGER NOT NULL,
                 body TEXT NOT NULL
             );
             CREATE TABLE IF NOT EXISTS skipped (
                 client_ref TEXT PRIMARY KEY,
                 order_id INTEGER NOT NULL,
                 token_no INTEGER,
                 action TEXT NOT NULL,
                 reason TEXT NOT NULL,
                 at TEXT NOT NULL
             );",
        )?;
        Ok(Store { conn: Mutex::new(conn) })
    }

    /// Save orders from the server (OrderPresenter shape plus `sync_seq`). An order already
    /// here is replaced only by a newer version of it.
    pub fn upsert_orders(&self, orders: &[Value]) -> rusqlite::Result<usize> {
        let mut conn = self.conn.lock().unwrap();
        let tx = conn.transaction()?;
        let mut saved = 0;
        for order in orders {
            let Some(id) = order["id"].as_i64() else { continue };
            let seq = order["sync_seq"].as_i64().unwrap_or(0);
            saved += tx.execute(
                "INSERT INTO orders (id, sync_seq, status, token_no, created_at, doc) VALUES (?1, ?2, ?3, ?4, ?5, ?6)
                 ON CONFLICT(id) DO UPDATE SET sync_seq = excluded.sync_seq, status = excluded.status,
                     token_no = excluded.token_no, created_at = excluded.created_at, doc = excluded.doc
                 WHERE excluded.sync_seq >= orders.sync_seq",
                params![
                    id,
                    seq,
                    order["status"].as_str().unwrap_or(""),
                    order["token_no"].as_i64(),
                    order["created_at"].as_str(),
                    order.to_string(),
                ],
            )?;
        }
        tx.commit()?;
        Ok(saved)
    }

    /// What the order board shows: open orders, oldest first (as on the server), with the
    /// changes still waiting to be sent already made.
    pub fn open_orders(&self) -> rusqlite::Result<Vec<Value>> {
        let placeholders = OPEN_STATUSES.map(|s| format!("'{s}'")).join(",");
        let docs = self.docs(
            &format!("SELECT doc FROM orders WHERE status IN ({placeholders}) OR id IN (SELECT order_id FROM outbox) ORDER BY id"),
            [],
        )?;
        Ok(docs.into_iter().filter(|o| OPEN_STATUSES.contains(&o["status"].as_str().unwrap_or(""))).collect())
    }

    /// Recent orders of any status, newest first, optionally matching phone, name or token.
    pub fn history(&self, search: &str, limit: u32) -> rusqlite::Result<Vec<Value>> {
        let search = search.trim();
        if search.is_empty() {
            return self.docs("SELECT doc FROM orders ORDER BY id DESC LIMIT ?1", params![limit]);
        }
        let like = format!("%{search}%");
        let token: i64 = search.parse().unwrap_or(-1);
        self.docs(
            "SELECT doc FROM orders
             WHERE json_extract(doc, '$.customer_phone') LIKE ?1 OR json_extract(doc, '$.customer_name') LIKE ?1 OR token_no = ?2
             ORDER BY id DESC LIMIT ?3",
            params![like, token, limit],
        )
    }

    pub fn order(&self, id: i64) -> rusqlite::Result<Option<Value>> {
        Ok(self.docs("SELECT doc FROM orders WHERE id = ?1", params![id])?.into_iter().next())
    }

    /// Orders as stored, with the waiting changes laid over them.
    fn docs(&self, sql: &str, params: impl rusqlite::Params) -> rusqlite::Result<Vec<Value>> {
        let conn = self.conn.lock().unwrap();
        let waiting = Self::waiting(&conn)?;
        let mut stmt = conn.prepare(sql)?;
        let rows = stmt.query_map(params, |row| row.get::<_, String>(0))?;
        Ok(rows
            .filter_map(|r| r.ok())
            .filter_map(|doc| serde_json::from_str::<Value>(&doc).ok())
            .map(|mut doc| {
                if let Some(changes) = doc["id"].as_i64().and_then(|id| waiting.get(&id)) {
                    for change in changes {
                        overlay(&mut doc, change);
                    }
                }
                doc
            })
            .collect())
    }

    fn waiting(conn: &Connection) -> rusqlite::Result<HashMap<i64, Vec<Value>>> {
        let mut stmt = conn.prepare("SELECT order_id, body FROM outbox ORDER BY seq")?;
        let mut map: HashMap<i64, Vec<Value>> = HashMap::new();
        for row in stmt.query_map([], |r| Ok((r.get::<_, i64>(0)?, r.get::<_, String>(1)?)))? {
            let (id, body) = row?;
            if let Ok(body) = serde_json::from_str(&body) {
                map.entry(id).or_default().push(body);
            }
        }
        Ok(map)
    }

    /// Queue a status change made without internet, from the dashboard. `input` is what the
    /// browser sent: `{order_id, action, message?, reason?}`. Returns the change's id.
    pub fn enqueue(&self, input: &Value) -> Result<String, String> {
        let order_id = input["order_id"].as_i64().ok_or("order_id")?;
        let action = input["action"].as_str().filter(|a| OFFLINE_ACTIONS.contains(a)).ok_or("action")?;
        let text = |key: &str, max: usize| -> Result<Option<String>, String> {
            match input[key].as_str().map(str::trim).filter(|t| !t.is_empty()) {
                Some(t) if t.chars().count() > max => Err(key.to_string()),
                other => Ok(other.map(String::from)),
            }
        };
        let message = text("message", 500)?;
        let reason = text("reason", 255)?;
        if (action == "problem" && message.is_none()) || (action == "cancel" && reason.is_none()) {
            return Err(if action == "problem" { "message" } else { "reason" }.into());
        }
        if self.order(order_id).map_err(|e| e.to_string())?.is_none() {
            return Err("order_id".into());
        }

        let client_ref = new_ref();
        let body = json!({
            "client_ref": client_ref,
            "order_id": order_id,
            "action": action,
            "message": message,
            "reason": reason,
            "made_at": chrono::Utc::now().to_rfc3339(),
        });
        let conn = self.conn.lock().unwrap();
        conn.execute(
            "INSERT INTO outbox (client_ref, order_id, body) VALUES (?1, ?2, ?3)",
            params![client_ref, order_id, body.to_string()],
        )
        .map_err(|e| e.to_string())?;
        Self::bump_rev(&conn);
        Ok(client_ref)
    }

    /// Changes waiting to be sent, oldest first: they go in the order the shop made them.
    pub fn outbox(&self) -> rusqlite::Result<Vec<Queued>> {
        let conn = self.conn.lock().unwrap();
        let mut stmt = conn.prepare("SELECT client_ref, body FROM outbox ORDER BY seq")?;
        let rows = stmt.query_map([], |r| Ok((r.get::<_, String>(0)?, r.get::<_, String>(1)?)))?;
        Ok(rows
            .filter_map(|r| r.ok())
            .filter_map(|(client_ref, body)| serde_json::from_str(&body).ok().map(|body| Queued { client_ref, body }))
            .collect())
    }

    pub fn outbox_len(&self) -> usize {
        let conn = self.conn.lock().unwrap();
        conn.query_row("SELECT COUNT(*) FROM outbox", [], |r| r.get::<_, i64>(0)).unwrap_or(0) as usize
    }

    /// The server made the change: it comes back with the next pull.
    pub fn sent(&self, client_ref: &str) -> rusqlite::Result<()> {
        let conn = self.conn.lock().unwrap();
        conn.execute("DELETE FROM outbox WHERE client_ref = ?1", params![client_ref])?;
        Self::bump_rev(&conn);
        Ok(())
    }

    /// The server turned the change down (the order moved on meanwhile): it leaves the
    /// board, and the shop is told which token and why.
    pub fn skip(&self, client_ref: &str, reason: &str) -> rusqlite::Result<()> {
        let mut conn = self.conn.lock().unwrap();
        let tx = conn.transaction()?;
        let row: Option<(i64, String)> = tx
            .query_row("SELECT order_id, body FROM outbox WHERE client_ref = ?1", params![client_ref], |r| {
                Ok((r.get(0)?, r.get(1)?))
            })
            .optional()?;
        if let Some((order_id, body)) = row {
            let action = serde_json::from_str::<Value>(&body).ok().and_then(|b| b["action"].as_str().map(String::from)).unwrap_or_default();
            let token: Option<i64> =
                tx.query_row("SELECT token_no FROM orders WHERE id = ?1", params![order_id], |r| r.get(0)).optional()?.flatten();
            tx.execute(
                "INSERT OR REPLACE INTO skipped (client_ref, order_id, token_no, action, reason, at) VALUES (?1, ?2, ?3, ?4, ?5, ?6)",
                params![client_ref, order_id, token, action, reason, chrono::Utc::now().to_rfc3339()],
            )?;
            tx.execute("DELETE FROM outbox WHERE client_ref = ?1", params![client_ref])?;
        }
        Self::bump_rev(&tx);
        tx.commit()
    }

    /// Changes the server turned down, for the shop to see until it dismisses them.
    pub fn skipped(&self) -> rusqlite::Result<Vec<Value>> {
        let conn = self.conn.lock().unwrap();
        let mut stmt = conn.prepare("SELECT client_ref, order_id, token_no, action, reason, at FROM skipped ORDER BY at")?;
        let rows = stmt.query_map([], |r| {
            Ok(json!({
                "client_ref": r.get::<_, String>(0)?,
                "order_id": r.get::<_, i64>(1)?,
                "token_no": r.get::<_, Option<i64>>(2)?,
                "action": r.get::<_, String>(3)?,
                "reason": r.get::<_, String>(4)?,
                "at": r.get::<_, String>(5)?,
            }))
        })?;
        rows.collect()
    }

    pub fn clear_skipped(&self) -> rusqlite::Result<()> {
        let conn = self.conn.lock().unwrap();
        conn.execute("DELETE FROM skipped", [])?;
        Self::bump_rev(&conn);
        Ok(())
    }

    /// Goes up whenever the board changes here without a pull, so the browser fetches again.
    pub fn rev(&self) -> u64 {
        self.meta("rev").and_then(|v| v.parse().ok()).unwrap_or(0)
    }

    fn bump_rev(conn: &Connection) {
        let _ = conn.execute(
            "INSERT INTO meta (key, value) VALUES ('rev', '1')
             ON CONFLICT(key) DO UPDATE SET value = CAST(value AS INTEGER) + 1",
            [],
        );
    }

    pub fn meta(&self, key: &str) -> Option<String> {
        let conn = self.conn.lock().unwrap();
        conn.query_row("SELECT value FROM meta WHERE key = ?1", params![key], |r| r.get(0)).optional().ok().flatten()
    }

    pub fn set_meta(&self, key: &str, value: &str) -> rusqlite::Result<()> {
        let conn = self.conn.lock().unwrap();
        conn.execute(
            "INSERT INTO meta (key, value) VALUES (?1, ?2) ON CONFLICT(key) DO UPDATE SET value = excluded.value",
            params![key, value],
        )?;
        Ok(())
    }

    /// The last sync number received from the server.
    pub fn cursor(&self) -> u64 {
        self.meta("cursor").and_then(|v| v.parse().ok()).unwrap_or(0)
    }

    /// Forget everything (unpaired, or paired to another shop).
    pub fn clear(&self) -> rusqlite::Result<()> {
        let conn = self.conn.lock().unwrap();
        conn.execute_batch("DELETE FROM orders; DELETE FROM meta; DELETE FROM outbox; DELETE FROM skipped;")
    }
}

/// Make a waiting change on the order as the server would (OrderStatusActions), so the
/// board shows it at once.
fn overlay(doc: &mut Value, change: &Value) {
    let (status, column) = match change["action"].as_str() {
        Some("problem") => ("needs_customer", json!("new")),
        Some("ready") => ("ready", json!("ready")),
        Some("delivered") => ("delivered", Value::Null),
        Some("cancel") => ("cancelled", Value::Null),
        _ => return,
    };
    doc["status"] = json!(status);
    doc["column"] = column;
    match change["action"].as_str() {
        Some("problem") => doc["problem_message"] = change["message"].clone(),
        Some("ready") => doc["problem_message"] = Value::Null,
        Some("delivered") => doc["delivered_at"] = change["made_at"].clone(),
        _ => {}
    }
    // The board marks it: done here, not on the server yet.
    doc["offline_pending"] = json!(true);
}

/// 26 letters and digits, time first: the server's `client_ref`.
fn new_ref() -> String {
    const ALPHABET: &[u8] = b"0123456789ABCDEFGHJKMNPQRSTVWXYZ";
    let mut time = chrono::Utc::now().timestamp_millis() as u64;
    let mut out = [0u8; 26];
    for slot in out[..10].iter_mut().rev() {
        *slot = ALPHABET[(time % 32) as usize];
        time /= 32;
    }
    let mut rng = rand::rng();
    for slot in out[10..].iter_mut() {
        *slot = ALPHABET[rng.random_range(0..32)];
    }
    String::from_utf8(out.to_vec()).unwrap()
}

#[cfg(test)]
mod tests {
    use super::*;
    use serde_json::json;

    fn order(id: i64, seq: i64, status: &str) -> Value {
        json!({"id": id, "sync_seq": seq, "status": status, "token_no": id, "customer_name": format!("C{id}"), "customer_phone": "01711000000", "items": []})
    }

    #[test]
    fn open_orders_are_the_board_oldest_first() {
        let store = Store::in_memory().unwrap();
        store.upsert_orders(&[order(2, 2, "review"), order(1, 1, "received"), order(3, 3, "delivered")]).unwrap();
        let ids: Vec<i64> = store.open_orders().unwrap().iter().map(|o| o["id"].as_i64().unwrap()).collect();
        assert_eq!(ids, vec![1, 2]);
    }

    #[test]
    fn an_older_version_never_replaces_a_newer_one() {
        let store = Store::in_memory().unwrap();
        store.upsert_orders(&[order(1, 5, "ready")]).unwrap();
        store.upsert_orders(&[order(1, 3, "received")]).unwrap();
        assert_eq!(store.order(1).unwrap().unwrap()["status"], "ready");
        store.upsert_orders(&[order(1, 6, "delivered")]).unwrap();
        assert_eq!(store.order(1).unwrap().unwrap()["status"], "delivered");
        assert!(store.open_orders().unwrap().is_empty());
    }

    #[test]
    fn history_finds_by_token_name_or_phone() {
        let store = Store::in_memory().unwrap();
        store.upsert_orders(&[order(1, 1, "delivered"), order(12, 2, "ready")]).unwrap();
        assert_eq!(store.history("12", 10).unwrap()[0]["id"], 12);
        assert_eq!(store.history("C1", 10).unwrap().len(), 2); // C1 and C12
        assert_eq!(store.history("0171", 10).unwrap().len(), 2);
        assert_eq!(store.history("", 1).unwrap()[0]["id"], 12);
    }

    #[test]
    fn meta_and_cursor_survive_and_clear_empties() {
        let dir = tempfile::tempdir().unwrap();
        {
            let store = Store::open(dir.path()).unwrap();
            store.set_meta("cursor", "42").unwrap();
            store.upsert_orders(&[order(1, 1, "received")]).unwrap();
        }
        let store = Store::open(dir.path()).unwrap();
        assert_eq!(store.cursor(), 42);
        store.clear().unwrap();
        assert_eq!(store.cursor(), 0);
        assert!(store.open_orders().unwrap().is_empty());
    }

    #[test]
    fn a_queued_change_shows_at_once_and_survives_a_pull() {
        let store = Store::in_memory().unwrap();
        store.upsert_orders(&[order(1, 1, "ready"), order(2, 2, "received")]).unwrap();
        let rev = store.rev();

        let r = store.enqueue(&json!({"order_id": 1, "action": "delivered"})).unwrap();
        assert_eq!(r.len(), 26);
        assert!(r.chars().all(|c| c.is_ascii_alphanumeric()));
        assert!(store.rev() > rev);
        let ids: Vec<i64> = store.open_orders().unwrap().iter().map(|o| o["id"].as_i64().unwrap()).collect();
        assert_eq!(ids, vec![2]);
        let one = store.order(1).unwrap().unwrap();
        assert_eq!((one["status"].as_str(), one["offline_pending"].as_bool()), (Some("delivered"), Some(true)));

        // A pull with the server's older state does not bring it back to the board.
        store.upsert_orders(&[order(1, 3, "ready")]).unwrap();
        assert_eq!(store.open_orders().unwrap().len(), 1);

        // Sent: the server's version is what shows from now on.
        store.sent(&r).unwrap();
        assert_eq!(store.outbox_len(), 0);
        store.upsert_orders(&[order(1, 4, "delivered")]).unwrap();
        assert!(store.order(1).unwrap().unwrap().get("offline_pending").is_none());
    }

    #[test]
    fn problem_moves_to_new_and_a_skipped_change_comes_back() {
        let store = Store::in_memory().unwrap();
        store.upsert_orders(&[order(7, 1, "ready")]).unwrap();
        let r = store.enqueue(&json!({"order_id": 7, "action": "problem", "message": "ঝাপসা"})).unwrap();
        let o = store.order(7).unwrap().unwrap();
        assert_eq!(
            (o["status"].as_str(), o["column"].as_str(), o["problem_message"].as_str()),
            (Some("needs_customer"), Some("new"), Some("ঝাপসা"))
        );

        store.skip(&r, "closed").unwrap();
        assert_eq!(store.order(7).unwrap().unwrap()["status"], "ready");
        let skipped = store.skipped().unwrap();
        assert_eq!(
            (skipped[0]["token_no"].as_i64(), skipped[0]["action"].as_str(), skipped[0]["reason"].as_str()),
            (Some(7), Some("problem"), Some("closed"))
        );
        store.clear_skipped().unwrap();
        assert!(store.skipped().unwrap().is_empty());
    }

    #[test]
    fn changes_are_checked_and_kept_in_order() {
        let store = Store::in_memory().unwrap();
        store.upsert_orders(&[order(1, 1, "received")]).unwrap();
        assert_eq!(store.enqueue(&json!({"order_id": 1, "action": "paid"})), Err("action".into()));
        assert_eq!(store.enqueue(&json!({"order_id": 1, "action": "cancel", "reason": "  "})), Err("reason".into()));
        assert_eq!(store.enqueue(&json!({"order_id": 1, "action": "problem"})), Err("message".into()));
        assert_eq!(store.enqueue(&json!({"order_id": 9, "action": "ready"})), Err("order_id".into()));

        let a = store.enqueue(&json!({"order_id": 1, "action": "ready"})).unwrap();
        let b = store.enqueue(&json!({"order_id": 1, "action": "delivered"})).unwrap();
        let queued: Vec<String> = store.outbox().unwrap().into_iter().map(|q| q.client_ref).collect();
        assert_eq!(queued, vec![a, b]);
        assert_eq!(store.outbox().unwrap()[0].body["action"], "ready");
        store.clear().unwrap();
        assert_eq!(store.outbox_len(), 0);
    }
}
