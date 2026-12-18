//! DokanPrint tray app: wraps the agent core with a settings window, a counter window
//! (§9.7) and a tray icon. Everything that talks to the server lives in the core crate.

mod testpage;
mod tray;
mod updater;

use base64::Engine as _;
use dokanprint_agent::api::{ApiClient, Extra};
use dokanprint_agent::config::{Config, TokenStore};
use dokanprint_agent::counter;
use dokanprint_agent::print::{self, Job, JobKind, JobType, Printer};
use dokanprint_agent::local_api::{self, LocalApi};
use dokanprint_agent::store::Store;
use dokanprint_agent::worker::{AgentState, JobLog, Worker, WorkerEvent};
use dokanprint_agent::{convert, VERSION};
use serde::{Deserialize, Serialize};
use serde_json::{json, Value};
use std::path::{Path, PathBuf};
use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::{Arc, Mutex};
use std::time::Duration;
use tauri::{AppHandle, Emitter, Manager, WebviewUrl, WebviewWindowBuilder};
use tauri_plugin_notification::NotificationExt;

#[derive(Default)]
struct Shared {
    config: Config,
    state: AgentState,
    jobs: Vec<JobLog>,
    paused: Option<Arc<AtomicBool>>,
    stop: Option<Arc<AtomicBool>>,
    update: Option<(String, Option<String>)>,
    watcher: Option<Box<dyn std::any::Any + Send>>,
    /// Local-first (decision 99): the agent's own copy of the shop's orders.
    store: Option<Arc<Store>>,
    local_api: Option<LocalApi>,
}

type AppState = Mutex<Shared>;

fn shared(app: &AppHandle) -> std::sync::MutexGuard<'_, Shared> {
    app.state::<AppState>().inner().lock().unwrap_or_else(|e| e.into_inner())
}

fn token() -> Option<String> {
    TokenStore::default_store().get()
}

#[derive(Serialize)]
struct Status {
    version: &'static str,
    paired: bool,
    server_url: String,
    device_name: String,
    shop_name: Option<String>,
    state: AgentState,
    jobs: Vec<JobLog>,
    update: Option<(String, Option<String>)>,
    counter_dir: PathBuf,
    dry_run: bool,
}

#[tauri::command]
fn get_status(app: AppHandle) -> Status {
    let s = shared(&app);
    Status {
        version: VERSION,
        paired: token().is_some(),
        server_url: s.config.server_url.clone(),
        device_name: s.config.device_name.clone(),
        shop_name: s.state.shop_name.clone().or_else(|| s.config.shop_name.clone()),
        state: s.state.clone(),
        jobs: s.jobs.clone(),
        update: s.update.clone(),
        counter_dir: s.config.counter_folder(),
        dry_run: s.config.dry_run_dir.is_some(),
    }
}

#[tauri::command]
async fn pair(app: AppHandle, server_url: String, code: String, name: String) -> Result<String, String> {
    let base = server_url.trim().trim_end_matches('/').to_string();
    let device = name.trim().to_string();
    if !dokanprint_agent::config::is_secure_server(&base) {
        return Err("সার্ভারের ঠিকানা https:// দিয়ে শুরু হতে হবে।".into());
    }
    let resp = tauri::async_runtime::spawn_blocking({
        let (base, device) = (base.clone(), device.clone());
        move || ApiClient::new(&base, None).pair(&code, &device)
    })
    .await
    .map_err(|e| e.to_string())?
    .map_err(|e| match e {
        dokanprint_agent::ApiError::Http { status: 422, .. } => "কোডটা ভুল বা মেয়াদ শেষ।".to_string(),
        other => other.to_string(),
    })?;

    TokenStore::default_store().set(&resp.device_token).map_err(|e| e.to_string())?;
    {
        let mut s = shared(&app);
        s.config.server_url = base;
        if !device.is_empty() {
            s.config.device_name = device;
        }
        s.config.shop_name = Some(resp.shop.name.clone());
        s.config.save().map_err(|e| e.to_string())?;
    }
    start_worker(&app);
    Ok(resp.shop.name)
}

#[tauri::command]
fn unpair(app: AppHandle) -> Result<(), String> {
    stop_worker(&app);
    TokenStore::default_store().clear();
    let mut s = shared(&app);
    // Another shop may pair next: none of this shop's orders stay behind.
    s.local_api = None;
    if let Some(store) = &s.store {
        if let Err(e) = store.clear() {
            log::warn!("local db clear: {e}");
        }
    }
    s.config.shop_name = None;
    s.state = AgentState::default();
    s.config.save().map_err(|e| e.to_string())?;
    tray::update(&app, false, &s.state);
    Ok(())
}

#[tauri::command]
fn set_paused(app: AppHandle, paused: bool) -> Result<(), String> {
    let mut s = shared(&app);
    s.config.paused = paused;
    s.state.paused = paused;
    if let Some(flag) = &s.paused {
        flag.store(paused, Ordering::Relaxed);
    }
    s.config.save().map_err(|e| e.to_string())?;
    tray::update(&app, token().is_some(), &s.state);
    let _ = app.emit("agent-state", s.state.clone());
    Ok(())
}

pub(crate) fn toggle_pause(app: &AppHandle) {
    let paused = !shared(app).config.paused;
    let _ = set_paused(app.clone(), paused);
}

#[tauri::command]
async fn print_test_page(app: AppHandle, printer: Option<String>) -> Result<(), String> {
    let (config, shop) = {
        let s = shared(&app);
        (s.config.clone(), s.state.shop_name.clone().unwrap_or_default())
    };
    tauri::async_runtime::spawn_blocking(move || {
        let file = std::env::temp_dir().join("dokanprint-test-page.pdf");
        std::fs::write(&file, testpage::pdf(&shop, printer.as_deref().unwrap_or("default"))).map_err(|e| e.to_string())?;
        let job = Job {
            id: 0,
            token_no: 0,
            job_type: JobType::Print,
            kind: JobKind::Document,
            download_url: String::new(),
            sha256: None,
            file_name: None,
            page_range: None,
            copies: 1,
            color: false,
            duplex: false,
            paper: "A4".into(),
            scale: "noscale".into(),
            orientation: "portrait".into(),
            printer,
        };
        let result = Printer::detect(config.dry_run_dir.clone(), config.sumatra_path.clone()).print(&job, &file);
        let _ = std::fs::remove_file(file);
        result
    })
    .await
    .map_err(|e| e.to_string())?
}

/// Printing preferences of a printer, to set paper type and quality (Glossy / High for photos).
#[tauri::command]
async fn open_printer_preferences(printer: Option<String>) -> Result<(), String> {
    tauri::async_runtime::spawn_blocking(move || print::open_printer_preferences(printer.as_deref()))
        .await
        .map_err(|e| e.to_string())?
}

/// Windows printer settings, to add the same printer again as a separate photo printer.
#[tauri::command]
fn open_printer_settings() -> Result<(), String> {
    print::open_printer_settings()
}

#[tauri::command]
fn open_counter_folder(app: AppHandle) {
    open_counter_folder_inner(&app);
}

pub(crate) fn open_counter_folder_inner(app: &AppHandle) {
    use tauri_plugin_opener::OpenerExt;
    let dir = shared(app).config.counter_folder();
    let _ = counter::install(&dir);
    let _ = app.opener().open_path(dir.to_string_lossy(), None::<&str>);
}

#[derive(Serialize)]
struct CounterFile {
    path: PathBuf,
    name: String,
    kind: &'static str,
    word: bool,
    size: u64,
}

#[tauri::command]
fn counter_files(app: AppHandle) -> Vec<CounterFile> {
    let dir = shared(&app).config.counter_folder();
    counter::pending_files(&dir, Duration::from_secs(1))
        .into_iter()
        .filter_map(|path| {
            let kind = counter::classify(&path)?;
            Some(CounterFile {
                name: path.file_name()?.to_string_lossy().into_owned(),
                kind: kind.as_str(),
                word: counter::is_word(&path),
                size: std::fs::metadata(&path).map(|m| m.len()).unwrap_or(0),
                path,
            })
        })
        .collect()
}

/// Only files inside the counter folder may be read by the WebView.
fn inside_counter(app: &AppHandle, path: &Path) -> Result<PathBuf, String> {
    let dir = shared(app).config.counter_folder().canonicalize().map_err(|e| e.to_string())?;
    let file = path.canonicalize().map_err(|e| e.to_string())?;
    if file.parent() == Some(dir.as_path()) {
        Ok(file)
    } else {
        Err("file is not in the DokanPrint folder".into())
    }
}

#[tauri::command]
fn read_counter_file(app: AppHandle, path: PathBuf) -> Result<tauri::ipc::Response, String> {
    let file = inside_counter(&app, &path)?;
    std::fs::read(file).map(tauri::ipc::Response::new).map_err(|e| e.to_string())
}

#[tauri::command]
async fn counter_defaults(app: AppHandle) -> Result<Value, String> {
    let base = shared(&app).config.base_url();
    let t = token().ok_or("not paired")?;
    tauri::async_runtime::spawn_blocking(move || ApiClient::new(&base, Some(t)).defaults().map_err(|e| e.to_string()))
        .await
        .map_err(|e| e.to_string())?
}

/// What the Photo Engine produced in the counter window (base64 files).
#[derive(Deserialize)]
struct ProcessedPhoto {
    straightened: String,
    mask: Option<String>,
    #[serde(rename = "final")]
    final_jpeg: String,
    thumb: String,
    params: Value,
    warnings: Value,
}

#[derive(Deserialize)]
struct CounterItem {
    path: PathBuf,
    kind: String,
    preset_id: Option<u64>,
    copies: Option<u32>,
    color: Option<bool>,
    photo: Option<ProcessedPhoto>,
}

#[derive(Deserialize)]
struct CounterSubmit {
    items: Vec<CounterItem>,
    name: Option<String>,
    phone: Option<String>,
    note: Option<String>,
    print: bool,
}

#[tauri::command]
async fn counter_submit(app: AppHandle, request: CounterSubmit) -> Result<Value, String> {
    let (config, t) = (shared(&app).config.clone(), token().ok_or("not paired")?);
    let files: Vec<PathBuf> = request.items.iter().map(|i| inside_counter(&app, &i.path)).collect::<Result<_, _>>()?;

    tauri::async_runtime::spawn_blocking(move || -> Result<Value, String> {
        let api = ApiClient::new(&config.base_url(), Some(t));
        let chunk = api
            .defaults()
            .ok()
            .and_then(|d| d.get("chunk_bytes").and_then(Value::as_u64))
            .unwrap_or(2 * 1024 * 1024) as usize;
        let b64 = |s: &str| base64::engine::general_purpose::STANDARD.decode(s).map_err(|e| e.to_string());
        let tmp = std::env::temp_dir().join("dokanprint-counter");

        let mut items = Vec::new();
        for (item, file) in request.items.iter().zip(&files) {
            let name = file.file_name().unwrap_or_default().to_string_lossy().into_owned();
            let upload_id = if let Some(photo) = &item.photo {
                let extras = vec![
                    ("final", Extra::File("final.jpg".into(), "image/jpeg".into(), b64(&photo.final_jpeg)?)),
                    ("thumb", Extra::File("thumb.jpg".into(), "image/jpeg".into(), b64(&photo.thumb)?)),
                    ("photo_params", Extra::Text(photo.params.to_string())),
                    ("warnings", Extra::Text(photo.warnings.to_string())),
                ]
                .into_iter()
                .chain(photo.mask.as_deref().map(|m| b64(m).map(|d| ("mask", Extra::File("mask.png".into(), "image/png".into(), d)))).transpose()?)
                .collect::<Vec<_>>();
                api.counter_upload(&name, "photo", &b64(&photo.straightened)?, chunk, &extras)
            } else if counter::is_word(file) {
                // §9.7: Word files are converted here before upload.
                let pdf = convert::to_pdf(file, &tmp)?;
                let pages = convert::page_count(&pdf)?;
                let bytes = std::fs::read(&pdf).map_err(|e| e.to_string())?;
                let _ = std::fs::remove_file(&pdf);
                let pdf_name = Path::new(&name).with_extension("pdf").to_string_lossy().into_owned();
                api.counter_upload(&pdf_name, "document", &bytes, chunk, &[("page_count", Extra::Text(pages.to_string()))])
            } else {
                let bytes = std::fs::read(file).map_err(|e| e.to_string())?;
                api.counter_upload(&name, &item.kind, &bytes, chunk, &[])
            }
            .map_err(|e| e.to_string())?;

            items.push(json!({ "upload_id": upload_id, "preset_id": item.preset_id, "copies": item.copies, "color": item.color }));
        }

        let order = api
            .counter_order(&json!({
                "items": items,
                "name": request.name.filter(|s| !s.trim().is_empty()),
                "phone": request.phone.filter(|s| !s.trim().is_empty()),
                "note": request.note.filter(|s| !s.trim().is_empty()),
                "print": request.print,
            }))
            .map_err(|e| e.to_string())?;

        let dir = config.counter_folder();
        let today = chrono::Local::now();
        for file in &files {
            let _ = counter::move_to_sent(&dir, file, &today.format("%Y-%m-%d").to_string());
        }
        counter::cleanup_sent(&dir, config.sent_retention_days, today.date_naive());
        Ok(order)
    })
    .await
    .map_err(|e| e.to_string())?
}

pub(crate) fn show_main(app: &AppHandle) {
    if let Some(w) = app.get_webview_window("main") {
        let _ = w.show();
        let _ = w.unminimize();
        let _ = w.set_focus();
    }
}

fn show_counter(app: &AppHandle) {
    if let Some(w) = app.get_webview_window("counter") {
        let _ = w.show();
        let _ = w.set_focus();
        let _ = app.emit_to("counter", "counter-changed", ());
        return;
    }
    let _ = WebviewWindowBuilder::new(app, "counter", WebviewUrl::App("index.html#/counter".into()))
        .title("DokanPrint — কাউন্টার অর্ডার")
        .inner_size(720.0, 640.0)
        .always_on_top(true)
        .build();
}

pub(crate) fn stop_worker(app: &AppHandle) {
    if let Some(stop) = shared(app).stop.take() {
        stop.store(true, Ordering::Relaxed);
    }
}

/// Open the local database and serve it on 127.0.0.1 to the shop's own website only
/// (decision 99). Restarted on every pairing, since the allowed origin follows the server.
/// A failure here leaves printing working, just without the local copy.
fn start_local(app: &AppHandle, server_url: &str) -> Option<Arc<Store>> {
    let mut s = shared(app);
    s.local_api = None; // stops the old listener before the port is taken again
    if s.store.is_none() {
        match Store::open(&Config::dir()) {
            Ok(store) => s.store = Some(Arc::new(store)),
            Err(e) => {
                log::warn!("local db: {e}");
                return None;
            }
        }
    }
    let store = s.store.clone()?;
    match LocalApi::start(local_api::PORT, store.clone(), vec![local_api::origin_of(server_url)]) {
        Ok(api) => s.local_api = Some(api),
        Err(e) => log::warn!("local api on port {}: {e}", local_api::PORT),
    }
    Some(store)
}

fn start_worker(app: &AppHandle) {
    stop_worker(app);
    let Some(t) = token() else { return };
    let config = shared(app).config.clone();
    let handle = app.clone();
    let mut worker = Worker::new(&config, t, move |event| on_event(&handle, event));
    if let Some(store) = start_local(app, &config.server_url) {
        worker = worker.with_store(store);
    }
    {
        let mut s = shared(app);
        s.paused = Some(worker.paused_flag());
        s.stop = Some(worker.stop_flag());
    }
    std::thread::Builder::new()
        .name("dokanprint-worker".into())
        .spawn(move || worker.run())
        .expect("worker thread");
}

fn on_event(app: &AppHandle, event: WorkerEvent) {
    match &event {
        WorkerEvent::State(state) => {
            let mut s = shared(app);
            s.state = state.clone();
            tray::update(app, true, state);
        }
        WorkerEvent::Job(log) => {
            let mut s = shared(app);
            s.jobs.insert(0, log.clone());
            s.jobs.truncate(300);
            if !log.ok {
                let _ = app
                    .notification()
                    .builder()
                    .title(format!("টোকেন {} প্রিন্ট হয়নি", log.token_no))
                    .body(log.message.clone().unwrap_or_default())
                    .show();
            }
        }
        WorkerEvent::Update { version, url } => {
            // updater.rs installs it at a quiet moment.
            shared(app).update = Some((version.clone(), url.clone()));
        }
        WorkerEvent::Unpaired => {
            TokenStore::default_store().clear();
            let mut s = shared(app);
            s.local_api = None;
            if let Some(store) = &s.store {
                let _ = store.clear();
            }
            tray::update(app, false, &s.state);
            drop(s);
            show_main(app);
        }
    }
    let _ = app.emit("agent-event", &event);
}

/// Watch the counter folder; open the counter window when files settle there.
fn watch_counter(app: &AppHandle) {
    let dir = shared(app).config.counter_folder();
    if counter::install(&dir).is_err() {
        return;
    }
    let scheduled = Arc::new(AtomicBool::new(false));
    let handle = app.clone();
    let watched = dir.clone();
    let watcher = counter::watch(&watched, move || {
        if scheduled.swap(true, Ordering::SeqCst) {
            return;
        }
        let (handle, scheduled, dir) = (handle.clone(), scheduled.clone(), dir.clone());
        std::thread::spawn(move || {
            std::thread::sleep(Duration::from_millis(2500));
            scheduled.store(false, Ordering::SeqCst);
            if token().is_some() && !counter::pending_files(&dir, Duration::from_secs(2)).is_empty() {
                let h = handle.clone();
                let _ = handle.run_on_main_thread(move || show_counter(&h));
            }
        });
    });
    if let Ok(w) = watcher {
        shared(app).watcher = Some(Box::new(w));
    }
}

pub fn run() {
    env_logger::Builder::from_env(env_logger::Env::default().default_filter_or("info")).init();
    let config = Config::load();

    tauri::Builder::default()
        .plugin(tauri_plugin_single_instance::init(|app, _args, _cwd| show_main(app)))
        .plugin(tauri_plugin_autostart::init(tauri_plugin_autostart::MacosLauncher::LaunchAgent, Some(vec!["--minimized"])))
        .plugin(tauri_plugin_notification::init())
        .plugin(tauri_plugin_opener::init())
        .plugin(tauri_plugin_updater::Builder::new().build())
        .manage(Mutex::new(Shared { state: AgentState { paused: config.paused, ..Default::default() }, config, ..Default::default() }))
        .invoke_handler(tauri::generate_handler![
            get_status,
            pair,
            unpair,
            set_paused,
            print_test_page,
            open_printer_preferences,
            open_printer_settings,
            open_counter_folder,
            counter_files,
            read_counter_file,
            counter_defaults,
            counter_submit,
        ])
        .setup(|app| {
            let handle = app.handle().clone();
            tray::build(&handle)?;

            // §9.2: start with the computer.
            {
                use tauri_plugin_autostart::ManagerExt;
                let autostart = handle.autolaunch();
                if !autostart.is_enabled().unwrap_or(true) {
                    let _ = autostart.enable();
                }
            }

            let paired = token().is_some();
            tray::update(&handle, paired, &shared(&handle).state);
            if paired {
                start_worker(&handle);
            }
            if !paired || !std::env::args().any(|a| a == "--minimized") {
                show_main(&handle);
            }
            watch_counter(&handle);
            updater::start(&handle);
            Ok(())
        })
        .on_window_event(|window, event| {
            // Closing the settings window keeps the agent running in the tray.
            if let tauri::WindowEvent::CloseRequested { api, .. } = event {
                if window.label() == "main" {
                    api.prevent_close();
                    let _ = window.hide();
                }
            }
        })
        .run(tauri::generate_context!())
        .expect("error while running DokanPrint agent");
}
