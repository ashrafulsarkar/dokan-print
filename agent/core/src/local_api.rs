//! Local API (decision 99): the dashboard in the browser reads the local database from here,
//! online or not. Listens on 127.0.0.1 only. A web page may read it only when it comes
//! from the shop's own server (`Origin`), so no other site can see the shop's orders.

use crate::store::Store;
use serde_json::{json, Value};
use std::io;
use std::sync::Arc;
use std::thread::JoinHandle;
use tiny_http::{Header, Method, Request, Response, Server};

/// A queued change is a few hundred bytes; anything far bigger is not one.
const MAX_BODY: u64 = 16 * 1024;

/// Fixed, so the dashboard knows where to look.
pub const PORT: u16 = 17580;

pub struct LocalApi {
    server: Arc<Server>,
    thread: Option<JoinHandle<()>>,
    pub port: u16,
}

impl LocalApi {
    /// `origins`: who may read from a browser, e.g. `https://dokanprint.com`.
    pub fn start(port: u16, store: Arc<Store>, origins: Vec<String>) -> io::Result<LocalApi> {
        let server = Arc::new(Server::http(("127.0.0.1", port)).map_err(|e| io::Error::other(e.to_string()))?);
        let port = server.server_addr().to_ip().map(|a| a.port()).unwrap_or(port);
        let worker = server.clone();
        let thread = std::thread::Builder::new().name("dokanprint-local-api".into()).spawn(move || {
            for request in worker.incoming_requests() {
                handle(request, &store, &origins);
            }
        })?;
        Ok(LocalApi { server, thread: Some(thread), port })
    }
}

impl Drop for LocalApi {
    fn drop(&mut self) {
        self.server.unblock();
        if let Some(t) = self.thread.take() {
            let _ = t.join();
        }
    }
}

/// `https://dokanprint.com/anything` → `https://dokanprint.com`.
pub fn origin_of(url: &str) -> String {
    match url.split_once("://") {
        Some((scheme, rest)) => format!("{scheme}://{}", rest.split('/').next().unwrap_or("")),
        None => url.trim_end_matches('/').to_string(),
    }
}

fn header(name: &str, value: &str) -> Header {
    Header::from_bytes(name.as_bytes(), value.as_bytes()).expect("valid header")
}

fn handle(mut request: Request, store: &Store, origins: &[String]) {
    let origin = request.headers().iter().find(|h| h.field.equiv("Origin")).map(|h| h.value.as_str().to_string());

    // A browser page from anywhere else gets nothing.
    if let Some(o) = &origin {
        if !origins.iter().any(|allowed| allowed == o) {
            let _ = request.respond(Response::from_string("forbidden").with_status_code(403));
            return;
        }
    }

    let mut cors = vec![header("Vary", "Origin")];
    if let Some(o) = &origin {
        cors.push(header("Access-Control-Allow-Origin", o));
    }

    if request.method() == &Method::Options {
        cors.extend([
            header("Access-Control-Allow-Methods", "GET, POST, OPTIONS"),
            header("Access-Control-Allow-Headers", "Content-Type"),
            // Chrome asks before a public site may reach 127.0.0.1 (Private Network Access).
            header("Access-Control-Allow-Private-Network", "true"),
            header("Access-Control-Max-Age", "600"),
        ]);
        let mut response = Response::empty(204);
        for h in cors {
            response.add_header(h);
        }
        let _ = request.respond(response);
        return;
    }

    let (status, body) = match request.method() {
        Method::Get => route(request.url(), store),
        Method::Post => {
            let url = request.url().to_string();
            let mut raw = String::new();
            let read = io::Read::read_to_string(&mut io::Read::take(request.as_reader(), MAX_BODY), &mut raw);
            match (read, serde_json::from_str::<Value>(&raw)) {
                (Ok(_), Ok(input)) => post(&url, &input, store),
                _ => (400, json!({"error": "body"})),
            }
        }
        _ => (405, json!({"error": "method"})),
    };

    let mut response = Response::from_string(body.to_string()).with_status_code(status);
    response.add_header(header("Content-Type", "application/json; charset=utf-8"));
    response.add_header(header("Cache-Control", "no-store"));
    for h in cors {
        response.add_header(h);
    }
    let _ = request.respond(response);
}

fn route(url: &str, store: &Store) -> (u16, Value) {
    let (path, query) = url.split_once('?').unwrap_or((url, ""));
    let param = |key: &str| {
        query.split('&').filter_map(|p| p.split_once('=')).find(|(k, _)| *k == key).map(|(_, v)| decode(v))
    };
    let ok = |v: rusqlite::Result<Value>| match v {
        Ok(v) => (200, v),
        Err(e) => (500, json!({"error": e.to_string()})),
    };

    match path.trim_end_matches('/') {
        "/v1/status" => (
            200,
            json!({
                "cursor": store.cursor(),
                "rev": store.rev(),
                "pending": store.outbox_len(),
                "skipped": store.skipped().unwrap_or_default(),
                "synced_at": store.meta("synced_at"),
                "version": crate::VERSION,
            }),
        ),
        "/v1/orders" => ok(store.open_orders().map(Value::from)),
        "/v1/history" => {
            let limit = param("limit").and_then(|l| l.parse().ok()).unwrap_or(30).clamp(1, 200);
            ok(store.history(&param("q").unwrap_or_default(), limit).map(Value::from))
        }
        "/v1/reference" => (200, store.meta("reference").and_then(|r| serde_json::from_str(&r).ok()).unwrap_or(Value::Null)),
        p if p.starts_with("/v1/orders/") => match p["/v1/orders/".len()..].parse::<i64>() {
            Ok(id) => match store.order(id) {
                Ok(Some(order)) => (200, order),
                Ok(None) => (404, json!({"error": "not found"})),
                Err(e) => (500, json!({"error": e.to_string()})),
            },
            Err(_) => (404, json!({"error": "not found"})),
        },
        _ => (404, json!({"error": "not found"})),
    }
}

/// Writes (decision 100): a status change made on the board, queued until the agent can
/// send it; and dismissing the list of changes the server turned down.
fn post(url: &str, input: &Value, store: &Store) -> (u16, Value) {
    match url.split_once('?').map_or(url, |(p, _)| p).trim_end_matches('/') {
        "/v1/actions" => match store.enqueue(input) {
            Ok(client_ref) => (202, json!({"client_ref": client_ref})),
            Err(field) => (422, json!({"error": field})),
        },
        "/v1/skipped/clear" => match store.clear_skipped() {
            Ok(()) => (200, json!({})),
            Err(e) => (500, json!({"error": e.to_string()})),
        },
        _ => (404, json!({"error": "not found"})),
    }
}

/// `%E0%A6%95+x` → `ক x` (query strings from the browser).
fn decode(s: &str) -> String {
    let bytes = s.as_bytes();
    let mut out = Vec::with_capacity(bytes.len());
    let mut i = 0;
    while i < bytes.len() {
        match bytes[i] {
            b'+' => out.push(b' '),
            b'%' if i + 2 < bytes.len() => {
                match u8::from_str_radix(std::str::from_utf8(&bytes[i + 1..i + 3]).unwrap_or("zz"), 16) {
                    Ok(b) => {
                        out.push(b);
                        i += 2;
                    }
                    Err(_) => out.push(b'%'),
                }
            }
            b => out.push(b),
        }
        i += 1;
    }
    String::from_utf8_lossy(&out).into_owned()
}

#[cfg(test)]
mod tests {
    use super::*;

    fn start() -> (LocalApi, Arc<Store>) {
        let store = Arc::new(Store::in_memory().unwrap());
        store
            .upsert_orders(&[
                json!({"id": 1, "sync_seq": 1, "status": "received", "token_no": 1, "customer_name": "করিম", "items": []}),
                json!({"id": 2, "sync_seq": 2, "status": "delivered", "token_no": 2, "items": []}),
            ])
            .unwrap();
        let api = LocalApi::start(0, store.clone(), vec!["https://dokanprint.com".into()]).unwrap();
        (api, store)
    }

    #[allow(clippy::result_large_err)] // ureq's own error type, test helper only
    fn get(api: &LocalApi, path: &str, origin: Option<&str>) -> Result<ureq::Response, ureq::Error> {
        let mut req = ureq::get(&format!("http://127.0.0.1:{}{path}", api.port));
        if let Some(o) = origin {
            req = req.set("Origin", o);
        }
        req.call()
    }

    #[test]
    fn the_shops_own_site_reads_the_board() {
        let (api, _) = start();
        let resp = get(&api, "/v1/orders", Some("https://dokanprint.com")).unwrap();
        assert_eq!(resp.header("Access-Control-Allow-Origin"), Some("https://dokanprint.com"));
        let orders: Value = resp.into_json().unwrap();
        assert_eq!(orders.as_array().unwrap().len(), 1);
        assert_eq!(orders[0]["id"], 1);
    }

    #[test]
    fn another_website_is_refused() {
        let (api, _) = start();
        match get(&api, "/v1/orders", Some("https://evil.example")) {
            Err(ureq::Error::Status(403, _)) => {}
            other => panic!("expected 403, got {other:?}"),
        }
    }

    #[test]
    fn the_preflight_allows_the_private_network() {
        let (api, _) = start();
        let resp = ureq::request("OPTIONS", &format!("http://127.0.0.1:{}/v1/orders", api.port))
            .set("Origin", "https://dokanprint.com")
            .set("Access-Control-Request-Private-Network", "true")
            .call()
            .unwrap();
        assert_eq!(resp.status(), 204);
        assert_eq!(resp.header("Access-Control-Allow-Private-Network"), Some("true"));
    }

    #[test]
    fn history_search_single_order_and_status() {
        let (api, store) = start();
        let found: Value = get(&api, "/v1/history?q=%E0%A6%95%E0%A6%B0%E0%A6%BF%E0%A6%AE", None).unwrap().into_json().unwrap();
        assert_eq!(found[0]["id"], 1);
        let one: Value = get(&api, "/v1/orders/2", None).unwrap().into_json().unwrap();
        assert_eq!(one["status"], "delivered");
        assert!(matches!(get(&api, "/v1/orders/9", None), Err(ureq::Error::Status(404, _))));
        store.set_meta("cursor", "2").unwrap();
        let status: Value = get(&api, "/v1/status", None).unwrap().into_json().unwrap();
        assert_eq!(status["cursor"], 2);
    }

    #[allow(clippy::result_large_err)]
    fn post(api: &LocalApi, path: &str, origin: &str, body: Value) -> Result<ureq::Response, ureq::Error> {
        ureq::post(&format!("http://127.0.0.1:{}{path}", api.port)).set("Origin", origin).send_json(body)
    }

    #[test]
    fn the_board_queues_a_change_made_offline() {
        let (api, store) = start();
        let resp = post(&api, "/v1/actions", "https://dokanprint.com", json!({"order_id": 1, "action": "ready"})).unwrap();
        assert_eq!(resp.status(), 202);
        assert_eq!(resp.header("Access-Control-Allow-Origin"), Some("https://dokanprint.com"));
        assert_eq!(store.outbox_len(), 1);

        let status: Value = get(&api, "/v1/status", None).unwrap().into_json().unwrap();
        assert_eq!((status["pending"].as_u64(), status["rev"].as_u64().unwrap() > 0), (Some(1), true));
        let board: Value = get(&api, "/v1/orders", None).unwrap().into_json().unwrap();
        assert_eq!(board[0]["column"], "ready");

        match post(&api, "/v1/actions", "https://dokanprint.com", json!({"order_id": 1, "action": "cancel"})) {
            Err(ureq::Error::Status(422, r)) => assert_eq!(r.into_json::<Value>().unwrap()["error"], "reason"),
            other => panic!("expected 422, got {other:?}"),
        }
    }

    #[test]
    fn another_website_cannot_change_orders() {
        let (api, store) = start();
        assert!(matches!(
            post(&api, "/v1/actions", "https://evil.example", json!({"order_id": 1, "action": "delivered"})),
            Err(ureq::Error::Status(403, _))
        ));
        assert_eq!(store.outbox_len(), 0);
    }

    #[test]
    fn origins_are_cut_from_server_urls() {
        assert_eq!(origin_of("https://dokanprint.com/"), "https://dokanprint.com");
        assert_eq!(origin_of("http://127.0.0.1:8000/x/y"), "http://127.0.0.1:8000");
    }

    #[test]
    fn query_strings_are_decoded() {
        assert_eq!(decode("a+b%20c"), "a b c");
        assert_eq!(decode("100%"), "100%");
    }
}
