//! HTTP client for `/api/agent/*` (§13.1). Blocking (ureq): the worker runs on its own
//! thread and handles one job at a time.

use crate::print::Job;
use serde::{Deserialize, Serialize};
use serde_json::Value;
use sha2::{Digest, Sha256};
use std::io::{Read, Write};
use std::path::Path;
use std::time::Duration;

#[derive(Debug, thiserror::Error)]
pub enum ApiError {
    /// No connection / timeout: retry with backoff.
    #[error("network: {0}")]
    Network(String),
    /// The device token was revoked or is unknown: pair again.
    #[error("unauthorized")]
    Unauthorized,
    #[error("HTTP {status}: {message}")]
    Http { status: u16, message: String },
    #[error("{0}")]
    Other(String),
}

impl ApiError {
    pub fn is_network(&self) -> bool {
        matches!(self, ApiError::Network(_)) || matches!(self, ApiError::Http { status, .. } if *status >= 500 || *status == 429)
    }
}

pub type Result<T> = std::result::Result<T, ApiError>;

#[derive(Debug, Clone, Deserialize, Serialize)]
pub struct ShopInfo {
    pub id: u64,
    pub name: String,
}

#[derive(Debug, Clone, Deserialize)]
pub struct PairResponse {
    pub device_token: String,
    pub shop: ShopInfo,
}

#[derive(Debug, Clone, Deserialize, Default)]
pub struct DeviceConfig {
    pub document_printer: Option<String>,
    pub photo_printer: Option<String>,
    pub color_printer: Option<String>,
    #[serde(default)]
    pub accepts: Vec<String>,
    #[serde(default = "three")]
    pub poll_seconds: u64,
}

fn three() -> u64 {
    3
}

#[derive(Debug, Clone, Deserialize)]
pub struct HeartbeatResponse {
    pub config: DeviceConfig,
    pub shop: ShopInfo,
    pub signal_url: String,
    /// WebSocket that says when the signal file changed; none when push is not set up.
    #[serde(default)]
    pub push_url: Option<String>,
    pub latest_version: Option<String>,
    pub download_url: Option<String>,
}

#[derive(Clone)]
pub struct ApiClient {
    base: String,
    token: Option<String>,
    agent: ureq::Agent,
}

impl ApiClient {
    pub fn new(base_url: &str, token: Option<String>) -> Self {
        let agent = ureq::AgentBuilder::new()
            .timeout_connect(Duration::from_secs(10))
            .timeout_read(Duration::from_secs(120))
            .timeout_write(Duration::from_secs(120))
            .user_agent(&format!("DokanPrint-Agent/{}", crate::VERSION))
            .build();
        ApiClient { base: base_url.trim_end_matches('/').to_string(), token, agent }
    }

    pub fn url(&self, path: &str) -> String {
        format!("{}/api/agent/{}", self.base, path.trim_start_matches('/'))
    }

    fn auth(&self, req: ureq::Request) -> ureq::Request {
        let req = req.set("Accept", "application/json");
        match &self.token {
            Some(t) => req.set("Authorization", &format!("Bearer {t}")),
            None => req,
        }
    }

    /// `POST /pair` with the code from the dashboard (§9.1).
    pub fn pair(&self, code: &str, name: &str) -> Result<PairResponse> {
        let body = serde_json::json!({
            "code": code.trim(),
            "name": name,
            "os": crate::os_name(),
            "version": crate::VERSION,
        });
        let resp = self.agent.post(&self.url("pair")).set("Accept", "application/json").send_json(body);
        parse(resp)
    }

    pub fn heartbeat(&self, printers: &[String], paused: bool) -> Result<HeartbeatResponse> {
        let body = serde_json::json!({
            "version": crate::VERSION,
            "printers": printers,
            "paused": paused,
            "os": crate::os_name(),
        });
        parse(self.auth(self.agent.post(&self.url("heartbeat"))).send_json(body))
    }

    /// Claim the next job; `None` when the queue is empty (204).
    pub fn next_job(&self) -> Result<Option<Job>> {
        match self.auth(self.agent.get(&self.url("jobs/next"))).call() {
            Ok(r) if r.status() == 204 => Ok(None),
            other => parse(other).map(Some),
        }
    }

    /// Download a job's file to `dest`, checking SHA-256 when the server sent one.
    pub fn download(&self, job: &Job, dest: &Path) -> Result<()> {
        let resp = self.auth(self.agent.get(&job.download_url)).call().map_err(map_err)?;
        let mut reader = resp.into_reader().take(200 * 1024 * 1024);
        let mut file = std::fs::File::create(dest).map_err(|e| ApiError::Other(e.to_string()))?;
        let mut hasher = Sha256::new();
        let mut buf = [0u8; 64 * 1024];
        loop {
            let n = reader.read(&mut buf).map_err(|e| ApiError::Network(e.to_string()))?;
            if n == 0 {
                break;
            }
            hasher.update(&buf[..n]);
            file.write_all(&buf[..n]).map_err(|e| ApiError::Other(e.to_string()))?;
        }
        file.flush().map_err(|e| ApiError::Other(e.to_string()))?;
        if let Some(expected) = job.sha256.as_deref().filter(|s| !s.is_empty()) {
            let actual = hex::encode(hasher.finalize());
            if !actual.eq_ignore_ascii_case(expected) {
                return Err(ApiError::Other("file checksum mismatch".into()));
            }
        }
        Ok(())
    }

    /// Report `printed` or `failed` (§9.2).
    pub fn report(&self, job_id: u64, printed: bool, error: Option<&str>) -> Result<Value> {
        let body = serde_json::json!({
            "status": if printed { "printed" } else { "failed" },
            "error": error.map(|e| e.chars().take(1000).collect::<String>()),
        });
        parse(self.auth(self.agent.post(&self.url(&format!("jobs/{job_id}/status")))).send_json(body))
    }

    /// Upload the PDF made from a Word file.
    pub fn converted(&self, job_id: u64, pdf: &Path, page_count: u32) -> Result<Value> {
        let mut form = Multipart::new();
        form.text("page_count", &page_count.to_string());
        form.file("file", "converted.pdf", "application/pdf", &read(pdf)?);
        self.post_multipart(&format!("jobs/{job_id}/converted"), form)
    }

    /// Shop defaults and presets for the counter window (§9.7).
    pub fn defaults(&self) -> Result<Value> {
        parse(self.auth(self.agent.get(&self.url("defaults"))).call())
    }

    /// Chunked counter upload; `extras` go with the last chunk (mask, final, thumb, …).
    pub fn counter_upload(
        &self,
        name: &str,
        kind: &str,
        bytes: &[u8],
        chunk_bytes: usize,
        extras: &[(&str, Extra)],
    ) -> Result<String> {
        let chunk_bytes = chunk_bytes.max(64 * 1024);
        let total = bytes.len().div_ceil(chunk_bytes).max(1);
        let mut upload_id: Option<String> = None;
        for index in 0..total {
            let chunk = &bytes[index * chunk_bytes..((index + 1) * chunk_bytes).min(bytes.len())];
            let mut form = Multipart::new();
            match &upload_id {
                Some(id) => form.text("upload_id", id),
                None => {
                    form.text("kind", kind);
                    form.text("name", name);
                    form.text("size", &bytes.len().to_string());
                    form.text("total_chunks", &total.to_string());
                }
            }
            form.text("chunk_index", &index.to_string());
            form.file("chunk", "chunk", "application/octet-stream", chunk);
            if index == total - 1 {
                for (key, extra) in extras {
                    match extra {
                        Extra::Text(t) => form.text(key, t),
                        Extra::File(name, mime, data) => form.file(key, name, mime, data),
                    }
                }
            }
            let resp = self.retry(|| self.post_multipart("counter-uploads", form.clone()))?;
            upload_id = resp.get("upload_id").and_then(Value::as_str).map(String::from);
            if upload_id.is_none() {
                return Err(ApiError::Other("no upload id".into()));
            }
        }
        Ok(upload_id.unwrap_or_default())
    }

    /// Local-first pull (decision 99): orders changed after sync number `after`.
    pub fn sync_orders(&self, after: u64, limit: u32) -> Result<Value> {
        let url = format!("{}?after={after}&limit={limit}", self.url("sync/orders"));
        parse(self.auth(self.agent.get(&url)).call())
    }

    /// Push (decision 100): one status change the shop made without internet.
    pub fn sync_action(&self, body: &Value) -> Result<Value> {
        parse(self.auth(self.agent.post(&self.url("sync/actions"))).send_json(body.clone()))
    }

    /// Presets, services, counters and papers for the order board.
    pub fn sync_reference(&self) -> Result<Value> {
        parse(self.auth(self.agent.get(&self.url("sync/reference"))).call())
    }

    /// Create the counter order (source = counter).
    pub fn counter_order(&self, body: &Value) -> Result<Value> {
        parse(self.auth(self.agent.post(&self.url("counter-orders"))).send_json(body.clone()))
    }

    /// The shop's signal number (a static file, no PHP).
    pub fn signal(&self, signal_url: &str) -> Result<u64> {
        let sep = if signal_url.contains('?') { '&' } else { '?' };
        let url = format!("{signal_url}{sep}t={}", chrono::Utc::now().timestamp_millis());
        let v: Value = parse(self.agent.get(&url).set("Cache-Control", "no-cache").call())?;
        Ok(v.get("v").and_then(Value::as_u64).unwrap_or(0))
    }

    fn post_multipart(&self, path: &str, form: Multipart) -> Result<Value> {
        let (content_type, body) = form.finish();
        parse(self.auth(self.agent.post(&self.url(path))).set("Content-Type", &content_type).send_bytes(&body))
    }

    /// Up to 5 tries for network errors (weak shop internet).
    fn retry<T>(&self, mut f: impl FnMut() -> Result<T>) -> Result<T> {
        let mut delay = Duration::from_millis(500);
        for attempt in 0.. {
            match f() {
                Err(e) if e.is_network() && attempt < 4 => {
                    std::thread::sleep(delay);
                    delay *= 2;
                }
                other => return other,
            }
        }
        unreachable!()
    }
}

#[derive(Clone)]
pub enum Extra {
    Text(String),
    File(String, String, Vec<u8>),
}

fn read(path: &Path) -> Result<Vec<u8>> {
    std::fs::read(path).map_err(|e| ApiError::Other(e.to_string()))
}

fn map_err(e: ureq::Error) -> ApiError {
    match e {
        ureq::Error::Status(401, _) => ApiError::Unauthorized,
        ureq::Error::Status(status, resp) => {
            let text = resp.into_string().unwrap_or_default();
            let message = serde_json::from_str::<Value>(&text)
                .ok()
                .and_then(|v| v.get("message").and_then(Value::as_str).map(String::from))
                .unwrap_or_else(|| text.chars().take(200).collect());
            ApiError::Http { status, message }
        }
        ureq::Error::Transport(t) => ApiError::Network(t.to_string()),
    }
}

fn parse<T: serde::de::DeserializeOwned>(resp: std::result::Result<ureq::Response, ureq::Error>) -> Result<T> {
    let resp = resp.map_err(map_err)?;
    resp.into_json::<T>().map_err(|e| ApiError::Other(format!("bad response: {e}")))
}

/// Minimal multipart/form-data builder.
#[derive(Clone)]
pub struct Multipart {
    boundary: String,
    body: Vec<u8>,
}

impl Default for Multipart {
    fn default() -> Self {
        Self::new()
    }
}

impl Multipart {
    pub fn new() -> Self {
        let boundary = format!("----DokanPrint{:016x}", rand::random::<u64>());
        Multipart { boundary, body: Vec::new() }
    }

    pub fn text(&mut self, name: &str, value: &str) {
        self.header(name, None, None);
        self.body.extend_from_slice(value.as_bytes());
        self.body.extend_from_slice(b"\r\n");
    }

    pub fn file(&mut self, name: &str, filename: &str, mime: &str, data: &[u8]) {
        self.header(name, Some(filename), Some(mime));
        self.body.extend_from_slice(data);
        self.body.extend_from_slice(b"\r\n");
    }

    fn header(&mut self, name: &str, filename: Option<&str>, mime: Option<&str>) {
        let clean = |s: &str| s.replace(['"', '\r', '\n'], "_");
        let mut h = format!("--{}\r\nContent-Disposition: form-data; name=\"{}\"", self.boundary, clean(name));
        if let Some(f) = filename {
            h.push_str(&format!("; filename=\"{}\"", clean(f)));
        }
        h.push_str("\r\n");
        if let Some(m) = mime {
            h.push_str(&format!("Content-Type: {m}\r\n"));
        }
        h.push_str("\r\n");
        self.body.extend_from_slice(h.as_bytes());
    }

    pub fn finish(mut self) -> (String, Vec<u8>) {
        self.body.extend_from_slice(format!("--{}--\r\n", self.boundary).as_bytes());
        (format!("multipart/form-data; boundary={}", self.boundary), self.body)
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn urls_are_built_from_the_server_base() {
        let c = ApiClient::new("http://127.0.0.1:8000/", None);
        assert_eq!(c.url("jobs/next"), "http://127.0.0.1:8000/api/agent/jobs/next");
    }

    #[test]
    fn multipart_body_is_well_formed() {
        let mut m = Multipart::new();
        m.text("page_count", "3");
        m.file("file", "a\"b.pdf", "application/pdf", b"%PDF");
        let boundary = m.boundary.clone();
        let (ct, body) = m.finish();
        let body = String::from_utf8(body).unwrap();
        assert_eq!(ct, format!("multipart/form-data; boundary={boundary}"));
        assert!(body.contains("name=\"page_count\"\r\n\r\n3\r\n"));
        assert!(body.contains("filename=\"a_b.pdf\"\r\nContent-Type: application/pdf\r\n\r\n%PDF\r\n"));
        assert!(body.ends_with(&format!("--{boundary}--\r\n")));
    }

    #[test]
    fn server_errors_and_429_are_retryable_but_422_is_not() {
        assert!(ApiError::Network("x".into()).is_network());
        assert!(ApiError::Http { status: 503, message: String::new() }.is_network());
        assert!(ApiError::Http { status: 429, message: String::new() }.is_network());
        assert!(!ApiError::Http { status: 422, message: String::new() }.is_network());
        assert!(!ApiError::Unauthorized.is_network());
    }
}
