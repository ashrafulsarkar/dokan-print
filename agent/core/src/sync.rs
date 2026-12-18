//! Local-first sync, pull side (decision 99): bring the local database up to the server's
//! orders. The server numbers every change; the agent asks for what came after the last
//! number it has, a page at a time.

use crate::api::{ApiClient, ApiError, Result};
use crate::store::Store;
use serde_json::Value;

const PAGE: u32 = 100;

/// Pull until the server has nothing newer. Returns how many orders were saved.
pub fn pull(api: &ApiClient, store: &Store) -> Result<usize> {
    pull_with(|after| api.sync_orders(after, PAGE), store)
}

/// `fetch(after)` returns one page: `{orders: [...], cursor: N, more: bool}`.
pub fn pull_with(mut fetch: impl FnMut(u64) -> Result<Value>, store: &Store) -> Result<usize> {
    let mut saved = 0;
    // A page with `more` must move the cursor on; this guards against a server that does not.
    for _ in 0..1000 {
        let after = store.cursor();
        let page = fetch(after)?;
        let orders = page["orders"].as_array().cloned().unwrap_or_default();
        saved += store.upsert_orders(&orders).map_err(db)?;
        let cursor = page["cursor"].as_u64().unwrap_or(after);
        store.set_meta("cursor", &cursor.to_string()).map_err(db)?;
        store.set_meta("synced_at", &chrono::Utc::now().to_rfc3339()).map_err(db)?;
        if !page["more"].as_bool().unwrap_or(false) || cursor <= after {
            break;
        }
    }
    Ok(saved)
}

/// Send the changes made without internet (decision 100), oldest first. Stops at the
/// first one that cannot go yet (offline, server busy), so they keep their order.
/// Returns how many left the queue.
pub fn push(api: &ApiClient, store: &Store) -> Result<usize> {
    push_with(|body| api.sync_action(body), store)
}

/// `send(body)` answers `{outcome: applied|skipped, reason}`.
pub fn push_with(mut send: impl FnMut(&Value) -> Result<Value>, store: &Store) -> Result<usize> {
    let mut done = 0;
    for queued in store.outbox().map_err(db)? {
        match send(&queued.body) {
            Ok(answer) if answer["outcome"] == "skipped" => {
                store.skip(&queued.client_ref, answer["reason"].as_str().unwrap_or("unknown")).map_err(db)?;
            }
            Ok(_) => store.sent(&queued.client_ref).map_err(db)?,
            // The server will never take it (its rules changed under an old agent): show it
            // to the shop instead of blocking every change behind it. Anything else (404 from
            // a server not updated yet, 429, 5xx) waits and is sent again.
            Err(ApiError::Http { status: 422, .. }) => {
                store.skip(&queued.client_ref, "invalid").map_err(db)?;
            }
            Err(e) => return Err(e),
        }
        done += 1;
    }
    Ok(done)
}

/// Board reference data (presets, services, counters), kept as one JSON value.
pub fn pull_reference(api: &ApiClient, store: &Store) -> Result<()> {
    let reference = api.sync_reference()?;
    store.set_meta("reference", &reference.to_string()).map_err(db)
}

fn db(e: rusqlite::Error) -> crate::api::ApiError {
    crate::api::ApiError::Other(format!("local database: {e}"))
}

#[cfg(test)]
mod tests {
    use super::*;
    use serde_json::json;

    fn order(id: i64, seq: i64) -> Value {
        json!({"id": id, "sync_seq": seq, "status": "received", "token_no": id, "items": []})
    }

    #[test]
    fn pulls_page_after_page_and_keeps_the_cursor() {
        let store = Store::in_memory().unwrap();
        let mut asked = vec![];
        let saved = pull_with(
            |after| {
                asked.push(after);
                Ok(match after {
                    0 => json!({"orders": [order(1, 1), order(2, 2)], "cursor": 2, "more": true}),
                    2 => json!({"orders": [order(3, 3)], "cursor": 3, "more": false}),
                    _ => unreachable!(),
                })
            },
            &store,
        )
        .unwrap();
        assert_eq!(saved, 3);
        assert_eq!(asked, vec![0, 2]);
        assert_eq!(store.cursor(), 3);
        assert!(store.meta("synced_at").is_some());

        // Next time it asks only for what came after 3.
        let mut next = None;
        pull_with(|after| { next = Some(after); Ok(json!({"orders": [], "cursor": 3, "more": false})) }, &store).unwrap();
        assert_eq!(next, Some(3));
    }

    #[test]
    fn a_failed_page_keeps_what_came_before() {
        let store = Store::in_memory().unwrap();
        let result = pull_with(
            |after| match after {
                0 => Ok(json!({"orders": [order(1, 1)], "cursor": 1, "more": true})),
                _ => Err(crate::api::ApiError::Network("offline".into())),
            },
            &store,
        );
        assert!(result.is_err());
        assert_eq!(store.cursor(), 1);
        assert_eq!(store.open_orders().unwrap().len(), 1);
    }

    #[test]
    fn push_sends_in_order_and_stops_when_offline() {
        let store = Store::in_memory().unwrap();
        store.upsert_orders(&[order(1, 1), order(2, 2), order(3, 3)]).unwrap();
        let first = store.enqueue(&json!({"order_id": 1, "action": "ready"})).unwrap();
        store.enqueue(&json!({"order_id": 2, "action": "delivered"})).unwrap();
        store.enqueue(&json!({"order_id": 3, "action": "ready"})).unwrap();

        let mut sent = vec![];
        let result = push_with(
            |body| {
                sent.push(body["order_id"].as_i64().unwrap());
                match body["order_id"].as_i64() {
                    Some(1) => Ok(json!({"outcome": "applied"})),
                    Some(2) => Ok(json!({"outcome": "skipped", "reason": "cancelled"})),
                    _ => Err(ApiError::Network("offline".into())),
                }
            },
            &store,
        );
        assert!(result.is_err());
        assert_eq!(sent, vec![1, 2, 3]);
        // 1 went, 2 was turned down and is shown to the shop, 3 waits for the next try.
        assert_eq!(store.outbox_len(), 1);
        assert!(store.outbox().unwrap().iter().all(|q| q.client_ref != first));
        assert_eq!(store.skipped().unwrap()[0]["reason"], "cancelled");
    }

    #[test]
    fn push_keeps_a_change_an_old_server_does_not_know() {
        let store = Store::in_memory().unwrap();
        store.upsert_orders(&[order(1, 1)]).unwrap();
        store.enqueue(&json!({"order_id": 1, "action": "ready"})).unwrap();
        let not_yet = push_with(|_| Err(ApiError::Http { status: 404, message: String::new() }), &store);
        assert!(not_yet.is_err());
        assert_eq!(store.outbox_len(), 1);

        push_with(|_| Err(ApiError::Http { status: 422, message: String::new() }), &store).unwrap();
        assert_eq!(store.outbox_len(), 0);
        assert_eq!(store.skipped().unwrap()[0]["reason"], "invalid");
    }

    #[test]
    fn a_cursor_that_does_not_move_stops_the_loop() {
        let store = Store::in_memory().unwrap();
        let mut calls = 0;
        pull_with(|_| { calls += 1; Ok(json!({"orders": [], "cursor": 0, "more": true})) }, &store).unwrap();
        assert_eq!(calls, 1);
    }
}
