//! Counter folder and "DokanPrint-এ পাঠান" (§9.7).
//!
//! Files dropped into Documents\DokanPrint (or sent there with the Explorer Send To menu,
//! which simply copies into a folder shortcut — no admin rights, no shell extension)
//! become counter orders. After upload they move to "পাঠানো হয়েছে\<date>\" and are
//! deleted after a week.

use std::path::{Path, PathBuf};
use std::time::{Duration, SystemTime};

pub const SENT_DIR: &str = "পাঠানো হয়েছে";
pub const SEND_TO_NAME: &str = "DokanPrint-এ পাঠান";

#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum FileKind {
    Photo,
    Document,
}

impl FileKind {
    pub fn as_str(self) -> &'static str {
        match self {
            FileKind::Photo => "photo",
            FileKind::Document => "document",
        }
    }
}

pub fn classify(path: &Path) -> Option<FileKind> {
    let ext = path.extension()?.to_string_lossy().to_ascii_lowercase();
    match ext.as_str() {
        "jpg" | "jpeg" | "png" | "webp" | "heic" | "heif" => Some(FileKind::Photo),
        "pdf" | "doc" | "docx" => Some(FileKind::Document),
        _ => None,
    }
}

pub fn is_word(path: &Path) -> bool {
    matches!(
        path.extension().map(|e| e.to_string_lossy().to_ascii_lowercase()).as_deref(),
        Some("doc" | "docx")
    )
}

/// Files still being copied are skipped until they have been quiet for `settle`.
pub fn pending_files(dir: &Path, settle: Duration) -> Vec<PathBuf> {
    let Ok(entries) = std::fs::read_dir(dir) else {
        return Vec::new();
    };
    let now = SystemTime::now();
    let mut files: Vec<PathBuf> = entries
        .filter_map(Result::ok)
        .map(|e| e.path())
        .filter(|p| p.is_file())
        .filter(|p| {
            let name = p.file_name().map(|n| n.to_string_lossy().into_owned()).unwrap_or_default();
            !name.starts_with('.') && !name.starts_with("~$") && !name.ends_with(".tmp")
                && !name.ends_with(".crdownload") && !name.ends_with(".part") && !name.eq_ignore_ascii_case("desktop.ini")
        })
        .filter(|p| classify(p).is_some())
        .filter(|p| {
            std::fs::metadata(p)
                .and_then(|m| m.modified())
                .map(|m| now.duration_since(m).unwrap_or_default() >= settle)
                .unwrap_or(false)
        })
        .collect();
    files.sort();
    files
}

/// Move an uploaded file to `<dir>/পাঠানো হয়েছে/<YYYY-MM-DD>/`, never overwriting.
pub fn move_to_sent(dir: &Path, file: &Path, date: &str) -> std::io::Result<PathBuf> {
    let target_dir = dir.join(SENT_DIR).join(date);
    std::fs::create_dir_all(&target_dir)?;
    let name = file.file_name().unwrap_or_default().to_string_lossy().into_owned();
    let mut target = target_dir.join(&name);
    let mut n = 1;
    while target.exists() {
        let stem = Path::new(&name).file_stem().unwrap_or_default().to_string_lossy().into_owned();
        let ext = Path::new(&name).extension().map(|e| format!(".{}", e.to_string_lossy())).unwrap_or_default();
        target = target_dir.join(format!("{stem} ({n}){ext}"));
        n += 1;
    }
    if std::fs::rename(file, &target).is_err() {
        std::fs::copy(file, &target)?;
        std::fs::remove_file(file)?;
    }
    Ok(target)
}

/// Delete dated "sent" folders older than `days`.
pub fn cleanup_sent(dir: &Path, days: u32, today: chrono::NaiveDate) -> usize {
    let Ok(entries) = std::fs::read_dir(dir.join(SENT_DIR)) else {
        return 0;
    };
    let mut removed = 0;
    for entry in entries.filter_map(Result::ok) {
        let name = entry.file_name().to_string_lossy().into_owned();
        if let Ok(date) = chrono::NaiveDate::parse_from_str(&name, "%Y-%m-%d") {
            if (today - date).num_days() > i64::from(days) && std::fs::remove_dir_all(entry.path()).is_ok() {
                removed += 1;
            }
        }
    }
    removed
}

/// Create the folder plus the Desktop and Send To shortcuts (Windows).
pub fn install(dir: &Path) -> std::io::Result<()> {
    std::fs::create_dir_all(dir)?;
    #[cfg(windows)]
    {
        let mut targets = Vec::new();
        if let Some(appdata) = std::env::var_os("APPDATA") {
            targets.push(PathBuf::from(appdata).join("Microsoft\\Windows\\SendTo").join(format!("{SEND_TO_NAME}.lnk")));
        }
        if let Some(desktop) = dirs::desktop_dir() {
            targets.push(desktop.join("DokanPrint.lnk"));
        }
        for lnk in targets {
            if !lnk.exists() {
                let _ = shortcut(&lnk, dir);
            }
        }
    }
    Ok(())
}

#[cfg(windows)]
fn shortcut(lnk: &Path, target: &Path) -> Result<(), String> {
    let q = |p: &Path| p.to_string_lossy().replace('\'', "''");
    let script = format!(
        "$s = (New-Object -ComObject WScript.Shell).CreateShortcut('{}'); $s.TargetPath = '{}'; $s.Save()",
        q(lnk),
        q(target)
    );
    let mut cmd = std::process::Command::new("powershell");
    cmd.args(["-NoProfile", "-NonInteractive", "-Command", &script]);
    crate::print::hide_window(&mut cmd);
    cmd.status().map_err(|e| e.to_string()).map(|_| ())
}

/// Watch the folder (top level only); calls `on_change` for every create/modify.
pub fn watch(dir: &Path, on_change: impl Fn() + Send + 'static) -> notify::Result<notify::RecommendedWatcher> {
    use notify::{RecursiveMode, Watcher};
    let mut watcher = notify::recommended_watcher(move |res: notify::Result<notify::Event>| {
        if let Ok(event) = res {
            if event.kind.is_create() || event.kind.is_modify() {
                on_change();
            }
        }
    })?;
    watcher.watch(dir, RecursiveMode::NonRecursive)?;
    Ok(watcher)
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn classifies_files() {
        assert_eq!(classify(Path::new("a.JPG")), Some(FileKind::Photo));
        assert_eq!(classify(Path::new("b.docx")), Some(FileKind::Document));
        assert_eq!(classify(Path::new("c.exe")), None);
        assert!(is_word(Path::new("x.DOC")));
        assert!(!is_word(Path::new("x.pdf")));
    }

    #[test]
    fn pending_skips_temp_unsupported_and_unsettled_files() {
        let dir = tempfile::tempdir().unwrap();
        for name in ["a.pdf", "b.jpg", "~$c.docx", "d.crdownload", "e.exe", ".hidden.pdf"] {
            std::fs::write(dir.path().join(name), b"x").unwrap();
        }
        std::fs::create_dir(dir.path().join(SENT_DIR)).unwrap();
        let names: Vec<String> = pending_files(dir.path(), Duration::ZERO)
            .iter()
            .map(|p| p.file_name().unwrap().to_string_lossy().into_owned())
            .collect();
        assert_eq!(names, vec!["a.pdf", "b.jpg"]);
        assert!(pending_files(dir.path(), Duration::from_secs(3600)).is_empty());
    }

    #[test]
    fn sent_files_are_moved_without_overwriting_and_cleaned_up() {
        let dir = tempfile::tempdir().unwrap();
        for _ in 0..2 {
            std::fs::write(dir.path().join("a.pdf"), b"x").unwrap();
            move_to_sent(dir.path(), &dir.path().join("a.pdf"), "2026-01-01").unwrap();
        }
        let day = dir.path().join(SENT_DIR).join("2026-01-01");
        assert!(day.join("a.pdf").is_file());
        assert!(day.join("a (1).pdf").is_file());

        std::fs::create_dir_all(dir.path().join(SENT_DIR).join("2026-01-07")).unwrap();
        let today = chrono::NaiveDate::from_ymd_opt(2026, 1, 9).unwrap();
        assert_eq!(cleanup_sent(dir.path(), 7, today), 1);
        assert!(!day.exists());
        assert!(dir.path().join(SENT_DIR).join("2026-01-07").exists());
    }
}
