//! Push: one WebSocket to the Cloudflare Worker in `/push`, on its own thread. A message
//! carries no data, it only means "the signal file changed". While this is not connected
//! the worker reads the file every few seconds as before, so nothing depends on it.

use std::net::{TcpStream, ToSocketAddrs};
use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::Arc;
use std::time::{Duration, Instant};
use tungstenite::stream::MaybeTlsStream;
use tungstenite::{Error, Message, WebSocket};

const CONNECT_TIMEOUT: Duration = Duration::from_secs(10);
const PING_EVERY: Duration = Duration::from_secs(30);
/// How long a read waits: the thread looks at `stop` and the clock this often.
const READ_STEP: Duration = Duration::from_secs(2);
const FIRST_RETRY: Duration = Duration::from_secs(5);
const MAX_RETRY: Duration = Duration::from_secs(300);

#[derive(Default)]
struct Flags {
    connected: AtomicBool,
    changed: AtomicBool,
    stop: AtomicBool,
}

pub struct Push {
    url: String,
    flags: Arc<Flags>,
}

impl Push {
    /// Connect in the background and stay connected until dropped.
    pub fn connect(url: String) -> Self {
        let flags = Arc::new(Flags::default());
        let (thread_url, thread_flags) = (url.clone(), flags.clone());
        std::thread::spawn(move || run(&thread_url, &thread_flags));
        Push { url, flags }
    }

    pub fn url(&self) -> &str {
        &self.url
    }

    pub fn connected(&self) -> bool {
        self.flags.connected.load(Ordering::Acquire)
    }

    /// Something changed since the last `take_changed` (or we just connected and may have
    /// missed it).
    pub fn changed(&self) -> bool {
        self.flags.changed.load(Ordering::Acquire)
    }

    pub fn take_changed(&self) -> bool {
        self.flags.changed.swap(false, Ordering::AcqRel)
    }
}

impl Drop for Push {
    fn drop(&mut self) {
        self.flags.stop.store(true, Ordering::Release);
    }
}

fn run(url: &str, flags: &Flags) {
    let stopped = || flags.stop.load(Ordering::Acquire);
    let mut retry = FIRST_RETRY;
    while !stopped() {
        match open(url) {
            Ok(mut ws) => {
                let since = Instant::now();
                flags.changed.store(true, Ordering::Release);
                flags.connected.store(true, Ordering::Release);
                let end = listen(&mut ws, flags);
                flags.connected.store(false, Ordering::Release);
                log::info!("push: disconnected: {end}");
                if since.elapsed() > PING_EVERY {
                    retry = FIRST_RETRY;
                }
            }
            Err(e) => log::info!("push: {e}"),
        }
        // Spread out, so all shops do not come back in the same second.
        let wait = retry.mul_f64(0.75 + rand::random::<f64>() / 2.0);
        retry = (retry * 2).min(MAX_RETRY);
        let start = Instant::now();
        while start.elapsed() < wait && !stopped() {
            std::thread::sleep(Duration::from_millis(200));
        }
    }
}

type Socket = WebSocket<MaybeTlsStream<TcpStream>>;

fn open(url: &str) -> Result<Socket, String> {
    let uri: tungstenite::http::Uri = url.parse().map_err(|_| "bad address".to_string())?;
    let host = uri.host().ok_or("no host")?;
    let tls = uri.scheme_str() == Some("wss");
    // Same rule as the server address: no plain connection except on this computer.
    if !tls && !matches!(host, "localhost" | "127.0.0.1") {
        return Err("not a wss:// address".into());
    }
    let port = uri.port_u16().unwrap_or(if tls { 443 } else { 80 });
    let mut last = "address not found".to_string();
    for addr in (host, port).to_socket_addrs().map_err(|e| e.to_string())? {
        match TcpStream::connect_timeout(&addr, CONNECT_TIMEOUT) {
            Ok(tcp) => {
                let limits = tcp.set_read_timeout(Some(CONNECT_TIMEOUT)).and(tcp.set_write_timeout(Some(CONNECT_TIMEOUT)));
                limits.map_err(|e| e.to_string())?;
                let (ws, _) = tungstenite::client_tls(url, tcp).map_err(|e| e.to_string())?;
                let tcp = match ws.get_ref() {
                    MaybeTlsStream::Plain(s) => s,
                    MaybeTlsStream::Rustls(s) => &s.sock,
                    _ => return Err("unknown stream".into()),
                };
                tcp.set_read_timeout(Some(READ_STEP)).map_err(|e| e.to_string())?;
                return Ok(ws);
            }
            Err(e) => last = e.to_string(),
        }
    }
    Err(last)
}

/// Read until the connection is gone; returns why it ended.
fn listen(ws: &mut Socket, flags: &Flags) -> String {
    let mut last_ping = Instant::now();
    let mut waiting = false;
    while !flags.stop.load(Ordering::Acquire) {
        match ws.read() {
            Ok(message) => {
                waiting = false;
                if matches!(&message, Message::Text(t) if t.as_str() == "changed") {
                    flags.changed.store(true, Ordering::Release);
                }
            }
            Err(Error::Io(e)) if matches!(e.kind(), std::io::ErrorKind::WouldBlock | std::io::ErrorKind::TimedOut) => {}
            Err(e) => return e.to_string(),
        }
        if last_ping.elapsed() >= PING_EVERY {
            // A dead line does not close by itself: no answer to the last ping means lost.
            if waiting {
                return "no answer".into();
            }
            if let Err(e) = ws.send(Message::text("ping")) {
                return e.to_string();
            }
            waiting = true;
            last_ping = Instant::now();
        }
    }
    let _ = ws.close(None);
    let _ = ws.flush();
    "stopped".into()
}

#[cfg(test)]
mod tests {
    use super::*;
    use std::net::TcpListener;

    fn until(check: impl Fn() -> bool) -> bool {
        let start = Instant::now();
        while start.elapsed() < Duration::from_secs(10) {
            if check() {
                return true;
            }
            std::thread::sleep(Duration::from_millis(10));
        }
        false
    }

    #[test]
    fn a_message_marks_a_change_and_a_lost_line_is_noticed() {
        let server = TcpListener::bind("127.0.0.1:0").unwrap();
        let push = Push::connect(format!("ws://{}/ws/x?k=1", server.local_addr().unwrap()));
        let mut ws = tungstenite::accept(server.accept().unwrap().0).unwrap();

        // Connecting counts as a change: something may have been missed before.
        assert!(until(|| push.connected()) && push.take_changed());
        assert!(!push.changed());

        ws.send(Message::text("pong")).unwrap();
        ws.send(Message::text("changed")).unwrap();
        assert!(until(|| push.changed()));
        assert!(push.take_changed() && !push.take_changed());

        drop(ws);
        assert!(until(|| !push.connected()));
    }

    #[test]
    fn plain_connections_are_refused_except_on_this_computer() {
        assert!(open("ws://example.com/ws/x").unwrap_err().contains("wss"));
    }

    /// rustls panics here if the build has no crypto provider; a refused line is just an error.
    #[test]
    fn tls_is_set_up() {
        let server = TcpListener::bind("127.0.0.1:0").unwrap();
        let url = format!("wss://{}/ws/x", server.local_addr().unwrap());
        std::thread::spawn(move || drop(server.accept()));
        assert!(open(&url).is_err());
    }
}
