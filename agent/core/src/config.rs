//! Agent settings (JSON in the user's config folder) and the device token.
//!
//! The token goes to the OS credential store when built with `secure-store`
//! (Windows Credential Manager / macOS Keychain, §9.1); otherwise — and as a fallback
//! when the store is unavailable — to a `token` file readable only by the user.

use serde::{Deserialize, Serialize};
use std::path::{Path, PathBuf};

pub const DEFAULT_SERVER: &str = "https://dokanprint.com";

/// The device token and the customers' files must not travel unencrypted: only https, or
/// plain http to this same computer (development and tests).
pub fn is_secure_server(url: &str) -> bool {
    let url = url.trim().to_ascii_lowercase();
    if url.starts_with("https://") {
        return true;
    }
    let Some(rest) = url.strip_prefix("http://") else {
        return false;
    };
    let authority = rest.split('/').next().unwrap_or_default();
    let host = authority.split(':').next().unwrap_or_default();
    !authority.contains('@') && matches!(host, "localhost" | "127.0.0.1")
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct Config {
    pub server_url: String,
    pub device_name: String,
    pub shop_name: Option<String>,
    /// §9.6: copy files here instead of printing.
    pub dry_run_dir: Option<PathBuf>,
    /// §9.7: the "DokanPrint" counter folder.
    pub counter_dir: Option<PathBuf>,
    pub sumatra_path: Option<PathBuf>,
    pub paused: bool,
    /// Days to keep files in the counter folder's "sent" subfolder.
    pub sent_retention_days: u32,
}

impl Default for Config {
    fn default() -> Self {
        Config {
            server_url: DEFAULT_SERVER.into(),
            device_name: hostname(),
            shop_name: None,
            dry_run_dir: None,
            counter_dir: None,
            sumatra_path: None,
            paused: false,
            sent_retention_days: 7,
        }
    }
}

impl Config {
    /// `DOKANPRINT_HOME` overrides the folder (tests, several agents on one PC).
    pub fn dir() -> PathBuf {
        if let Some(home) = std::env::var_os("DOKANPRINT_HOME") {
            return PathBuf::from(home);
        }
        dirs::config_dir()
            .unwrap_or_else(|| PathBuf::from("."))
            .join("DokanPrint")
    }

    pub fn load() -> Config {
        Self::load_from(&Self::dir())
    }

    pub fn load_from(dir: &Path) -> Config {
        std::fs::read(dir.join("config.json"))
            .ok()
            .and_then(|bytes| serde_json::from_slice(&bytes).ok())
            .unwrap_or_default()
    }

    pub fn save(&self) -> std::io::Result<()> {
        self.save_to(&Self::dir())
    }

    pub fn save_to(&self, dir: &Path) -> std::io::Result<()> {
        std::fs::create_dir_all(dir)?;
        let tmp = dir.join("config.json.tmp");
        std::fs::write(&tmp, serde_json::to_vec_pretty(self)?)?;
        std::fs::rename(tmp, dir.join("config.json"))
    }

    /// Server URL without a trailing slash.
    pub fn base_url(&self) -> String {
        self.server_url.trim().trim_end_matches('/').to_string()
    }

    /// The counter folder, defaulting to Documents\DokanPrint.
    pub fn counter_folder(&self) -> PathBuf {
        self.counter_dir.clone().unwrap_or_else(|| {
            dirs::document_dir()
                .or_else(dirs::home_dir)
                .unwrap_or_else(|| PathBuf::from("."))
                .join("DokanPrint")
        })
    }
}

fn hostname() -> String {
    std::env::var("COMPUTERNAME")
        .or_else(|_| std::env::var("HOSTNAME"))
        .ok()
        .filter(|s| !s.is_empty())
        .unwrap_or_else(|| "Shop PC".into())
}

/// Device token storage.
pub struct TokenStore {
    dir: PathBuf,
}

impl TokenStore {
    pub fn new(dir: PathBuf) -> Self {
        TokenStore { dir }
    }

    pub fn default_store() -> Self {
        Self::new(Config::dir())
    }

    pub fn get(&self) -> Option<String> {
        #[cfg(feature = "secure-store")]
        if let Some(token) = self.keyring().and_then(|k| k.get_password().ok()) {
            return Some(token);
        }
        std::fs::read_to_string(self.dir.join("token"))
            .ok()
            .map(|s| s.trim().to_string())
            .filter(|s| !s.is_empty())
    }

    pub fn set(&self, token: &str) -> std::io::Result<()> {
        #[cfg(feature = "secure-store")]
        if self.keyring().map(|k| k.set_password(token).is_ok()).unwrap_or(false) {
            let _ = std::fs::remove_file(self.dir.join("token"));
            return Ok(());
        }
        std::fs::create_dir_all(&self.dir)?;
        let path = self.dir.join("token");
        std::fs::write(&path, token)?;
        restrict(&path);
        Ok(())
    }

    pub fn clear(&self) {
        #[cfg(feature = "secure-store")]
        if let Some(k) = self.keyring() {
            let _ = k.delete_credential();
        }
        let _ = std::fs::remove_file(self.dir.join("token"));
    }

    #[cfg(feature = "secure-store")]
    fn keyring(&self) -> Option<keyring::Entry> {
        let user = self.dir.to_string_lossy().into_owned();
        keyring::Entry::new("DokanPrint Agent", &user).ok()
    }
}

#[cfg(unix)]
fn restrict(path: &Path) {
    use std::os::unix::fs::PermissionsExt;
    let _ = std::fs::set_permissions(path, std::fs::Permissions::from_mode(0o600));
}

#[cfg(not(unix))]
fn restrict(_path: &Path) {}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn config_round_trips_and_fills_defaults() {
        let dir = tempfile::tempdir().unwrap();
        let mut c = Config::load_from(dir.path());
        assert_eq!(c.server_url, DEFAULT_SERVER);
        c.server_url = "http://127.0.0.1:8000/".into();
        c.paused = true;
        c.save_to(dir.path()).unwrap();
        let back = Config::load_from(dir.path());
        assert_eq!(back, c);
        assert_eq!(back.base_url(), "http://127.0.0.1:8000");

        std::fs::write(dir.path().join("config.json"), r#"{"paused": true}"#).unwrap();
        let partial = Config::load_from(dir.path());
        assert!(partial.paused);
        assert_eq!(partial.sent_retention_days, 7);
    }

    #[test]
    fn only_https_or_this_computer_is_a_secure_server() {
        for ok in ["https://dokanprint.com", " HTTPS://dokanprint.com/ ", "http://localhost:8000", "http://127.0.0.1:8000/"] {
            assert!(is_secure_server(ok), "{ok}");
        }
        for bad in ["http://dokanprint.com", "http://localhost.evil.com", "http://localhost:x@evil.com", "ftp://a", "dokanprint.com", ""] {
            assert!(!is_secure_server(bad), "{bad}");
        }
    }

    #[test]
    fn token_file_store() {
        let dir = tempfile::tempdir().unwrap();
        let store = TokenStore::new(dir.path().to_path_buf());
        assert_eq!(store.get(), None);
        store.set("dpa_abc").unwrap();
        assert_eq!(store.get().as_deref(), Some("dpa_abc"));
        store.clear();
        assert_eq!(store.get(), None);
    }
}
