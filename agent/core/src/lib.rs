//! DokanPrint print agent core (§9). Shared by the Tauri tray app and the headless CLI.
//!
//! The agent never prints anything the server did not hand it: it claims one job at a
//! time, checks the file's SHA-256, prints with SumatraPDF (Windows) or CUPS `lp`
//! (Linux/macOS) — or copies the file to a folder in dry-run mode — and reports back.

pub mod api;
pub mod config;
pub mod convert;
pub mod counter;
pub mod local_api;
pub mod print;
pub mod push;
pub mod store;
pub mod sync;
pub mod worker;

pub use api::{ApiClient, ApiError};
pub use config::Config;
pub use print::{Job, JobKind, JobType};
pub use worker::{AgentState, Worker, WorkerEvent};

/// Agent version reported in heartbeats.
pub const VERSION: &str = env!("CARGO_PKG_VERSION");

/// Short OS name for the server ("windows", "macos", "linux").
pub fn os_name() -> &'static str {
    std::env::consts::OS
}
