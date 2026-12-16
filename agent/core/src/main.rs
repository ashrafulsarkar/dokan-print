//! Headless agent CLI — the same worker as the tray app, for servers, tests and
//! troubleshooting.
//!
//!   dokanprint-agent pair --server URL --code CODE [--name NAME]
//!   dokanprint-agent run [--dry-run DIR] [--once]
//!   dokanprint-agent counter [--dir DIR] [--print]
//!   dokanprint-agent printers | status | unpair
//!
//! `DOKANPRINT_HOME` chooses the settings folder.

use dokanprint_agent::api::{ApiClient, Extra};
use dokanprint_agent::config::{Config, TokenStore};
use dokanprint_agent::counter;
use dokanprint_agent::print::list_printers;
use dokanprint_agent::{Worker, WorkerEvent};
use std::process::ExitCode;
use std::time::Duration;

fn main() -> ExitCode {
    env_logger::Builder::from_env(env_logger::Env::default().default_filter_or("info")).init();
    let args: Vec<String> = std::env::args().skip(1).collect();
    let flag = |name: &str| args.iter().any(|a| a == name);
    let opt = |name: &str| args.iter().position(|a| a == name).and_then(|i| args.get(i + 1)).cloned();

    let result = match args.first().map(String::as_str) {
        Some("pair") => pair(opt("--server"), opt("--code"), opt("--name")),
        Some("run") => run(opt("--dry-run"), flag("--once")),
        Some("counter") => counter_cmd(opt("--dir"), flag("--print")),
        Some("printers") => {
            list_printers().iter().for_each(|p| println!("{p}"));
            Ok(())
        }
        Some("status") => status(),
        Some("unpair") => {
            TokenStore::default_store().clear();
            println!("unpaired");
            Ok(())
        }
        _ => Err(format!(
            "DokanPrint agent {}\nusage: dokanprint-agent <pair|run|counter|printers|status|unpair> [options]",
            dokanprint_agent::VERSION
        )),
    };

    match result {
        Ok(()) => ExitCode::SUCCESS,
        Err(e) => {
            eprintln!("{e}");
            ExitCode::FAILURE
        }
    }
}

fn pair(server: Option<String>, code: Option<String>, name: Option<String>) -> Result<(), String> {
    let mut config = Config::load();
    if let Some(s) = server {
        config.server_url = s;
    }
    if let Some(n) = name {
        config.device_name = n;
    }
    let code = code.ok_or("--code is required")?;
    if !dokanprint_agent::config::is_secure_server(&config.server_url) {
        return Err("the server address must start with https://".into());
    }
    let resp = ApiClient::new(&config.base_url(), None)
        .pair(&code, &config.device_name)
        .map_err(|e| e.to_string())?;
    TokenStore::default_store().set(&resp.device_token).map_err(|e| e.to_string())?;
    config.shop_name = Some(resp.shop.name.clone());
    config.save().map_err(|e| e.to_string())?;
    println!("paired with {}", resp.shop.name);
    Ok(())
}

fn token() -> Result<String, String> {
    TokenStore::default_store().get().ok_or_else(|| "not paired — run `dokanprint-agent pair` first".into())
}

fn run(dry_run: Option<String>, once: bool) -> Result<(), String> {
    let mut config = Config::load();
    if let Some(dir) = dry_run {
        config.dry_run_dir = Some(dir.into());
    }
    let mut worker = Worker::new(&config, token()?, |event| match event {
        WorkerEvent::Job(j) => println!(
            "job {} token {} {}: {}",
            j.id,
            j.token_no,
            j.kind,
            if j.ok { "ok".to_string() } else { format!("failed — {}", j.message.unwrap_or_default()) }
        ),
        WorkerEvent::State(s) => log::info!("online={} printing={} shop={:?}", s.online, s.printing, s.shop_name),
        WorkerEvent::Update { version, .. } => log::info!("new agent version {version} available"),
        WorkerEvent::Unpaired => log::error!("device token rejected — pair again"),
    });
    if once {
        let n = worker.run_once().map_err(|e| e.to_string())?;
        println!("{n} job(s) handled");
    } else {
        worker.run();
    }
    Ok(())
}

/// Upload everything in the counter folder as one counter order with shop defaults.
fn counter_cmd(dir: Option<String>, print: bool) -> Result<(), String> {
    let config = Config::load();
    let dir = dir.map(Into::into).unwrap_or_else(|| config.counter_folder());
    counter::install(&dir).map_err(|e| e.to_string())?;
    let files = counter::pending_files(&dir, Duration::from_secs(2));
    if files.is_empty() {
        println!("no files in {}", dir.display());
        return Ok(());
    }

    let api = ApiClient::new(&config.base_url(), Some(token()?));
    let defaults = api.defaults().map_err(|e| e.to_string())?;
    let chunk = defaults.get("chunk_bytes").and_then(|v| v.as_u64()).unwrap_or(2 * 1024 * 1024) as usize;

    let mut items = Vec::new();
    for file in &files {
        let kind = counter::classify(file).unwrap();
        let bytes = std::fs::read(file).map_err(|e| e.to_string())?;
        let name = file.file_name().unwrap().to_string_lossy().into_owned();
        let extras: Vec<(&str, Extra)> = Vec::new();
        let id = api.counter_upload(&name, kind.as_str(), &bytes, chunk, &extras).map_err(|e| e.to_string())?;
        items.push(serde_json::json!({ "upload_id": id }));
    }

    let order = api
        .counter_order(&serde_json::json!({ "items": items, "print": print }))
        .map_err(|e| e.to_string())?;
    let date = chrono::Local::now().format("%Y-%m-%d").to_string();
    for file in &files {
        counter::move_to_sent(&dir, file, &date).map_err(|e| e.to_string())?;
    }
    counter::cleanup_sent(&dir, config.sent_retention_days, chrono::Local::now().date_naive());
    println!("token {}", order.get("token_no").cloned().unwrap_or_default());
    Ok(())
}

fn status() -> Result<(), String> {
    let config = Config::load();
    println!("server: {}", config.base_url());
    println!("shop:   {}", config.shop_name.as_deref().unwrap_or("-"));
    println!("paired: {}", TokenStore::default_store().get().is_some());
    println!("dry-run: {:?}", config.dry_run_dir);
    Ok(())
}
