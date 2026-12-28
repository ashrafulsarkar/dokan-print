//! The polling loop (§9.2): heartbeat every 60 s, the shop's static signal file every
//! 3 s (no PHP), and the server's API only when that file changes: a new order, a status
//! change. A safety net asks anyway every 10 minutes, one job at a time.
//!
//! While the push connection (`push.rs`) is open the signal file is read only when it says
//! so, and every 5 minutes in case a message was lost.

use crate::api::{ApiClient, ApiError};
use crate::config::Config;
use crate::convert;
use crate::push::Push;
use crate::print::{list_printers, Job, JobKind, JobType, Printer};
use crate::store::Store;
use serde::Serialize;
use std::path::PathBuf;
use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::Arc;
use std::time::{Duration, Instant};

const HEARTBEAT_EVERY: Duration = Duration::from_secs(60);
/// The safety net when the signal file says nothing changed (a missed bump).
const DIRECT_POLL_EVERY: Duration = Duration::from_secs(600);
/// Board reference data (presets, services, counters) changes rarely.
const REFERENCE_EVERY: Duration = Duration::from_secs(600);
/// Changes made offline that the server would not take yet are retried this often, not
/// every round (that hammered the server with push + pull every 3 s).
const OUTBOX_RETRY_EVERY: Duration = Duration::from_secs(30);
/// How often the signal file is read anyway while push is connected.
const PUSH_SAFETY_EVERY: Duration = Duration::from_secs(300);
const PRINTERS_EVERY: Duration = Duration::from_secs(300);
const MAX_BACKOFF: Duration = Duration::from_secs(60);

#[derive(Debug, Clone, Serialize, Default, PartialEq)]
pub struct AgentState {
    pub online: bool,
    pub printing: bool,
    pub paused: bool,
    pub shop_name: Option<String>,
    pub last_error: Option<String>,
    pub printers: Vec<String>,
    /// Chosen on the dashboard (heartbeat); `None` means the Windows default printer.
    pub document_printer: Option<String>,
    /// Photos fall back to the document printer, as on the server.
    pub photo_printer: Option<String>,
}

#[derive(Debug, Clone, Serialize)]
pub struct JobLog {
    pub id: u64,
    pub token_no: u32,
    pub kind: String,
    pub ok: bool,
    pub message: Option<String>,
    pub at: String,
}

#[derive(Debug, Clone, Serialize)]
#[serde(tag = "type", rename_all = "snake_case")]
pub enum WorkerEvent {
    State(AgentState),
    Job(JobLog),
    Update { version: String, url: Option<String> },
    Unpaired,
}

pub struct Worker {
    api: ApiClient,
    printer: Printer,
    temp: PathBuf,
    paused: Arc<AtomicBool>,
    stop: Arc<AtomicBool>,
    on_event: Box<dyn Fn(WorkerEvent) + Send>,
    state: AgentState,
    signal_url: Option<String>,
    push: Option<Push>,
    poll: Duration,
    announced_update: Option<String>,
    /// Local-first (decision 99): the local database kept in step with the server.
    store: Option<Arc<Store>>,
}

impl Worker {
    /// Keep this local database in step with the server (decision 99).
    pub fn with_store(mut self, store: Arc<Store>) -> Self {
        self.store = Some(store);
        self
    }

    /// Send the changes made offline (decision 100), then pull what changed on the server
    /// into the local database. Only a lost connection or a revoked token stops the round;
    /// a local database error is logged, printing goes on.
    fn sync(&mut self) -> Result<(), ApiError> {
        let Some(store) = self.store.clone() else { return Ok(()) };
        let result = crate::sync::push(&self.api, &store).and_then(|_| crate::sync::pull(&self.api, &store));
        match result {
            Err(e) if e.is_network() || matches!(e, ApiError::Unauthorized) => Err(e),
            Err(e) => {
                log::warn!("sync: {e}");
                Ok(())
            }
            Ok(_) => Ok(()),
        }
    }

    pub fn new(config: &Config, token: String, on_event: impl Fn(WorkerEvent) + Send + 'static) -> Self {
        let temp = std::env::temp_dir().join("dokanprint-agent");
        Worker {
            api: ApiClient::new(&config.base_url(), Some(token)),
            printer: Printer::detect(config.dry_run_dir.clone(), config.sumatra_path.clone()),
            temp,
            paused: Arc::new(AtomicBool::new(config.paused)),
            stop: Arc::new(AtomicBool::new(false)),
            on_event: Box::new(on_event),
            state: AgentState { paused: config.paused, shop_name: config.shop_name.clone(), ..Default::default() },
            signal_url: None,
            push: None,
            poll: Duration::from_secs(3),
            announced_update: None,
            store: None,
        }
    }

    /// Shared flag for the "Pause printing" toggle.
    pub fn paused_flag(&self) -> Arc<AtomicBool> {
        self.paused.clone()
    }

    pub fn stop_flag(&self) -> Arc<AtomicBool> {
        self.stop.clone()
    }

    pub fn api(&self) -> &ApiClient {
        &self.api
    }

    /// Run until stopped or unpaired.
    pub fn run(&mut self) {
        let mut last_heartbeat: Option<Instant> = None;
        let mut last_printers: Option<Instant> = None;
        let mut last_direct = Instant::now() - DIRECT_POLL_EVERY;
        let mut last_reference: Option<Instant> = None;
        // When a round left the outbox as it was (the server would not take it yet).
        let mut outbox_stuck: Option<Instant> = None;
        let mut signal: Option<u64> = None;
        let mut last_signal: Option<Instant> = None;
        let mut backoff = self.poll;

        while !self.stop.load(Ordering::Relaxed) {
            let result = (|| -> Result<(), ApiError> {
                if last_heartbeat.is_none_or(|t| t.elapsed() >= HEARTBEAT_EVERY) {
                    if last_printers.is_none_or(|t| t.elapsed() >= PRINTERS_EVERY) {
                        self.state.printers = list_printers();
                        last_printers = Some(Instant::now());
                    }
                    self.heartbeat()?;
                    last_heartbeat = Some(Instant::now());
                }

                let idle = self.push.as_ref().is_some_and(|p| !p.take_changed() && p.connected())
                    && last_signal.is_some_and(|t| t.elapsed() < PUSH_SAFETY_EVERY);
                let current = if idle {
                    signal
                } else {
                    last_signal = Some(Instant::now());
                    self.signal_url.as_deref().and_then(|u| self.api.signal(u).ok())
                };
                let changed = current != signal || last_direct.elapsed() >= DIRECT_POLL_EVERY;
                // The local copy keeps up even while printing is paused; changes made offline
                // are retried every round until they are sent.
                let waiting = self.store.as_ref().map_or(0, |s| s.outbox_len());
                let queued = waiting > 0 && outbox_stuck.is_none_or(|t| t.elapsed() >= OUTBOX_RETRY_EVERY);
                if changed || queued {
                    self.sync()?;
                    let left = self.store.as_ref().map_or(0, |s| s.outbox_len());
                    outbox_stuck = (left > 0 && left >= waiting).then(Instant::now);
                }
                if let Some(store) = &self.store {
                    let due = last_reference.is_none_or(|t| t.elapsed() >= REFERENCE_EVERY);
                    let soon = changed && last_reference.is_none_or(|t| t.elapsed() >= HEARTBEAT_EVERY);
                    if due || soon {
                        match crate::sync::pull_reference(&self.api, store) {
                            Err(e) if e.is_network() || matches!(e, ApiError::Unauthorized) => return Err(e),
                            Err(e) => log::warn!("sync reference: {e}"),
                            Ok(()) => {}
                        }
                        last_reference = Some(Instant::now());
                    }
                }
                if !changed {
                    return Ok(());
                }
                signal = current;
                last_direct = Instant::now();
                if !self.paused.load(Ordering::Relaxed) {
                    self.drain()?;
                }
                Ok(())
            })();

            let wait = match result {
                Ok(()) => {
                    backoff = self.poll;
                    self.poll
                }
                Err(ApiError::Unauthorized) => {
                    self.set(|s| s.online = false);
                    (self.on_event)(WorkerEvent::Unpaired);
                    return;
                }
                Err(e) => {
                    let network = e.is_network();
                    self.set(|s| {
                        s.online = !network;
                        s.printing = false;
                        s.last_error = Some(e.to_string());
                    });
                    if network {
                        last_heartbeat = None; // re-announce as soon as we are back
                        last_signal = None;
                    }
                    let wait = backoff;
                    backoff = (backoff * 2).min(MAX_BACKOFF);
                    wait
                }
            };
            self.sleep(wait);
        }
    }

    /// One heartbeat plus every queued job (CLI `--once`, tests).
    pub fn run_once(&mut self) -> Result<usize, ApiError> {
        self.state.printers = list_printers();
        self.heartbeat()?;
        if self.paused.load(Ordering::Relaxed) {
            return Ok(0);
        }
        self.drain()
    }

    fn heartbeat(&mut self) -> Result<(), ApiError> {
        let hb = self.api.heartbeat(&self.state.printers, self.paused.load(Ordering::Relaxed))?;
        self.signal_url = Some(hb.signal_url.clone());
        if self.push.as_ref().map(Push::url) != hb.push_url.as_deref() {
            self.push = hb.push_url.clone().map(Push::connect);
        }
        self.poll = Duration::from_secs(hb.config.poll_seconds.clamp(2, 30));
        if let Some(latest) = hb.latest_version.filter(|v| newer(v, crate::VERSION)) {
            if self.announced_update.as_deref() != Some(&latest) {
                self.announced_update = Some(latest.clone());
                (self.on_event)(WorkerEvent::Update { version: latest, url: hb.download_url.clone() });
            }
        }
        let paused = self.paused.load(Ordering::Relaxed);
        let named = |p: &Option<String>| p.clone().filter(|p| !p.trim().is_empty());
        let document = named(&hb.config.document_printer);
        let photo = named(&hb.config.photo_printer).or_else(|| document.clone());
        self.set(|s| {
            s.online = true;
            s.paused = paused;
            s.shop_name = Some(hb.shop.name.clone());
            s.last_error = None;
            s.document_printer = document;
            s.photo_printer = photo;
        });
        Ok(())
    }

    /// Claim and handle jobs until the queue is empty.
    fn drain(&mut self) -> Result<usize, ApiError> {
        let mut handled = 0;
        while !self.stop.load(Ordering::Relaxed) && !self.paused.load(Ordering::Relaxed) {
            let Some(job) = self.api.next_job()? else { break };
            self.set(|s| s.printing = true);
            let log = self.process(&job);
            self.set(|s| s.printing = false);
            (self.on_event)(WorkerEvent::Job(log?));
            handled += 1;
        }
        Ok(handled)
    }

    fn process(&mut self, job: &Job) -> Result<JobLog, ApiError> {
        std::fs::create_dir_all(&self.temp).map_err(|e| ApiError::Other(e.to_string()))?;
        let ext = match job.job_type {
            JobType::Print => "pdf".to_string(),
            JobType::Convert => job
                .file_name
                .as_deref()
                .and_then(|n| std::path::Path::new(n).extension())
                .map(|e| e.to_string_lossy().to_ascii_lowercase())
                .filter(|e| e == "doc" || e == "docx")
                .unwrap_or_else(|| "docx".into()),
        };
        let file = self.temp.join(format!("job{}.{ext}", job.id));
        let convert_dir = self.temp.join(format!("conv{}", job.id));

        let outcome: Result<(), String> = match self.api.download(job, &file) {
            // Network trouble: leave the job claimed; the server re-queues it.
            Err(e) if e.is_network() || matches!(e, ApiError::Unauthorized) => {
                let _ = std::fs::remove_file(&file);
                return Err(e);
            }
            Err(e) => Err(e.to_string()),
            Ok(()) => match job.job_type {
                JobType::Print => self.printer.print(job, &file),
                JobType::Convert => convert::to_pdf(&file, &convert_dir).and_then(|pdf| {
                    let pages = convert::page_count(&pdf)?;
                    self.with_retry(|api| api.converted(job.id, &pdf, pages)).map(|_| ()).map_err(|e| e.to_string())
                }),
            },
        };

        let _ = std::fs::remove_file(&file);
        let _ = std::fs::remove_dir_all(&convert_dir);

        // A conversion reports through `converted`; everything else through `status`.
        let converted_ok = job.job_type == JobType::Convert && outcome.is_ok();
        if !converted_ok {
            let error = outcome.as_ref().err().map(String::as_str);
            self.with_retry(|api| api.report(job.id, outcome.is_ok(), error))?;
        }

        Ok(JobLog {
            id: job.id,
            token_no: job.token_no,
            kind: match (job.job_type, job.kind) {
                (JobType::Convert, _) => "convert",
                (_, JobKind::Photo) => "photo",
                _ => "document",
            }
            .into(),
            ok: outcome.is_ok(),
            message: outcome.err(),
            at: chrono::Local::now().format("%H:%M:%S").to_string(),
        })
    }

    fn with_retry<T>(&self, f: impl Fn(&ApiClient) -> Result<T, ApiError>) -> Result<T, ApiError> {
        let mut delay = Duration::from_secs(1);
        for attempt in 0.. {
            match f(&self.api) {
                Err(e) if e.is_network() && attempt < 5 => {
                    std::thread::sleep(delay);
                    delay = (delay * 2).min(MAX_BACKOFF);
                }
                other => return other,
            }
        }
        unreachable!()
    }

    fn set(&mut self, f: impl FnOnce(&mut AgentState)) {
        let before = self.state.clone();
        f(&mut self.state);
        if self.state != before {
            (self.on_event)(WorkerEvent::State(self.state.clone()));
        }
    }

    fn sleep(&self, total: Duration) {
        let step = Duration::from_millis(200);
        let start = Instant::now();
        // A push message ends an ordinary wait, not the back-off after an error.
        let pushed = || total <= self.poll && self.push.as_ref().is_some_and(Push::changed);
        while start.elapsed() < total && !self.stop.load(Ordering::Relaxed) && !pushed() {
            std::thread::sleep(step);
        }
    }
}

/// `a` is a newer dotted version than `b`.
pub fn newer(a: &str, b: &str) -> bool {
    let parse = |v: &str| -> Vec<u64> {
        v.trim_start_matches('v').split('.').map(|p| p.parse().unwrap_or(0)).collect()
    };
    parse(a) > parse(b)
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn version_comparison() {
        assert!(newer("0.2.0", "0.1.9"));
        assert!(newer("v1.0.0", "0.9.0"));
        assert!(!newer("0.1.0", "0.1.0"));
        assert!(!newer("0.1.0", "0.10.0"));
    }
}
