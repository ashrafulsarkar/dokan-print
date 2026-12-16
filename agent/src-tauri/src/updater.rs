//! Silent self-update. The agent-release workflow puts a signed installer and
//! `agent/latest.json` on the shop's server; this installs it when nothing is printing.

use crate::{shared, start_worker, stop_worker};
use std::time::{Duration, Instant, SystemTime, UNIX_EPOCH};
use tauri::{AppHandle, Manager};
use tauri_plugin_updater::UpdaterExt;

/// Without news from the heartbeat (e.g. not paired yet), still look this often.
const CHECK_EVERY: Duration = Duration::from_secs(6 * 3600);
const RETRY_AFTER: Duration = Duration::from_secs(30 * 60);
const TICK: Duration = Duration::from_secs(60);

pub fn start(app: &AppHandle) {
    let app = app.clone();
    std::thread::spawn(move || {
        let mut last_try: Option<Instant> = None;
        loop {
            std::thread::sleep(TICK);
            let announced = shared(&app).update.is_some();
            let wait = if announced { RETRY_AFTER } else { CHECK_EVERY };
            if last_try.is_some_and(|t| t.elapsed() < wait) || busy(&app) {
                continue;
            }
            last_try = Some(Instant::now());
            if let Err(e) = run(&app) {
                log::warn!("update: {e}");
            }
        }
    });
}

/// Printing, or a counter order is open on the screen.
fn busy(app: &AppHandle) -> bool {
    shared(app).state.printing || app.get_webview_window("counter").is_some()
}

fn run(app: &AppHandle) -> Result<(), String> {
    let base = shared(app).config.base_url();
    if base.is_empty() {
        return Ok(());
    }
    // The time in the query keeps a CDN from answering with an old file.
    let now = SystemTime::now().duration_since(UNIX_EPOCH).map(|d| d.as_secs()).unwrap_or(0);
    let url: tauri::Url = format!("{base}/agent/latest.json?t={now}").parse().map_err(|_| "bad server address".to_string())?;
    let updater = app
        .updater_builder()
        .endpoints(vec![url])
        .map_err(|e| e.to_string())?
        .timeout(Duration::from_secs(30 * 60))
        .build()
        .map_err(|e| e.to_string())?;

    let Some(update) = tauri::async_runtime::block_on(updater.check()).map_err(|e| e.to_string())? else {
        return Ok(());
    };
    // The signature is verified here, before anything runs.
    let installer =
        tauri::async_runtime::block_on(update.download(|_, _| {}, || {})).map_err(|e| e.to_string())?;

    // Take no new jobs and let the current one finish.
    stop_worker(app);
    std::thread::sleep(Duration::from_secs(5));
    if busy(app) {
        start_worker(app);
        return Err("busy, trying again later".into());
    }

    log::info!("installing version {}", update.version);
    // On Windows this ends the app; the installer opens the new version.
    if let Err(e) = update.install(installer) {
        start_worker(app);
        return Err(e.to_string());
    }
    app.restart();
}
