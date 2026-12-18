//! Print command building (§9.4, §9.5) and printer discovery.
//!
//! Argument building is pure so it can be unit tested without a printer.

use serde::{Deserialize, Serialize};
use std::path::{Path, PathBuf};
use std::process::Command;

#[derive(Debug, Clone, Copy, PartialEq, Eq, Serialize, Deserialize)]
#[serde(rename_all = "lowercase")]
pub enum JobType {
    Print,
    Convert,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Serialize, Deserialize)]
#[serde(rename_all = "lowercase")]
pub enum JobKind {
    Document,
    Photo,
}

/// A job as returned by `GET /api/agent/jobs/next`.
#[derive(Debug, Clone, PartialEq, Serialize, Deserialize)]
pub struct Job {
    pub id: u64,
    pub token_no: u32,
    #[serde(rename = "type")]
    pub job_type: JobType,
    pub kind: JobKind,
    pub download_url: String,
    #[serde(default)]
    pub sha256: Option<String>,
    #[serde(default)]
    pub file_name: Option<String>,
    #[serde(default)]
    pub page_range: Option<String>,
    #[serde(default = "one")]
    pub copies: u32,
    #[serde(default)]
    pub color: bool,
    #[serde(default)]
    pub duplex: bool,
    #[serde(default = "a4")]
    pub paper: String,
    /// "fit" for documents, "noscale" for photo sheets.
    #[serde(default = "fit")]
    pub scale: String,
    #[serde(default = "auto")]
    pub orientation: String,
    #[serde(default)]
    pub printer: Option<String>,
}

fn one() -> u32 {
    1
}
fn a4() -> String {
    "A4".into()
}
fn fit() -> String {
    "fit".into()
}
fn auto() -> String {
    "auto".into()
}

impl Job {
    /// Page range for the command line: only `N` and `N-M` parts survive (the server
    /// already normalises it; this is defence in depth).
    pub fn clean_page_range(&self) -> Option<String> {
        let valid = |part: &&str| {
            let mut bounds = part.split('-');
            let ok = |b: Option<&str>| b.is_some_and(|b| !b.is_empty() && b.len() <= 6 && b.chars().all(|c| c.is_ascii_digit()));
            match (bounds.next(), bounds.next(), bounds.next()) {
                (a, None, None) => ok(a),
                (a, b, None) => ok(a) && ok(b),
                _ => false,
            }
        };
        let parts: Vec<&str> = self.page_range.as_deref()?.split(',').map(str::trim).filter(valid).collect();
        (!parts.is_empty()).then(|| parts.join(","))
    }

    fn copies(&self) -> u32 {
        self.copies.clamp(1, 999)
    }

    fn is_photo_sheet(&self) -> bool {
        self.kind == JobKind::Photo || self.scale == "noscale"
    }
}

/// SumatraPDF paper names.
fn sumatra_paper(paper: &str) -> Option<&'static str> {
    match paper.to_ascii_uppercase().as_str() {
        "A4" => Some("A4"),
        "A5" => Some("A5"),
        "LEGAL" => Some("legal"),
        "LETTER" => Some("letter"),
        _ => None, // 4R photo paper: use the printer's configured paper
    }
}

/// `-print-settings` value, e.g. `2x,monochrome,paper=A4,fit,duplexlong,1-3,5`.
pub fn sumatra_settings(job: &Job) -> String {
    let mut parts = vec![format!("{}x", job.copies())];
    parts.push(if job.color { "color" } else { "monochrome" }.to_string());
    if let Some(paper) = sumatra_paper(&job.paper) {
        parts.push(format!("paper={paper}"));
    }
    parts.push(if job.is_photo_sheet() { "noscale" } else { "fit" }.to_string());
    parts.push(
        match (job.duplex, job.orientation.as_str()) {
            (false, _) => "simplex",
            (true, "landscape") => "duplexshort",
            (true, _) => "duplexlong",
        }
        .to_string(),
    );
    if let Some(range) = job.clean_page_range() {
        parts.push(range);
    }
    parts.join(",")
}

/// Arguments for `SumatraPDF.exe` (§9.4).
pub fn sumatra_args(job: &Job, file: &Path) -> Vec<String> {
    let mut args = Vec::new();
    match job.printer.as_deref().filter(|p| !p.trim().is_empty()) {
        Some(printer) => {
            args.push("-print-to".into());
            args.push(printer.to_string());
        }
        None => args.push("-print-to-default".into()),
    }
    args.push("-print-settings".into());
    args.push(sumatra_settings(job));
    args.push("-silent".into());
    args.push(file.to_string_lossy().into_owned());
    args
}

/// Arguments for CUPS `lp` (§9.5).
pub fn lp_args(job: &Job, file: &Path) -> Vec<String> {
    let mut args = Vec::new();
    if let Some(printer) = job.printer.as_deref().filter(|p| !p.trim().is_empty()) {
        args.push("-d".into());
        args.push(printer.to_string());
    }
    args.push("-n".into());
    args.push(job.copies().to_string());
    let media = match job.paper.to_ascii_uppercase().as_str() {
        "4R" => "4x6".to_string(),
        other => other.to_string(),
    };
    args.extend(["-o".into(), format!("media={media}")]);
    args.extend([
        "-o".into(),
        format!("print-color-mode={}", if job.color { "color" } else { "monochrome" }),
    ]);
    let sides = match (job.duplex, job.orientation.as_str()) {
        (false, _) => "one-sided",
        (true, "landscape") => "two-sided-short-edge",
        (true, _) => "two-sided-long-edge",
    };
    args.extend(["-o".into(), format!("sides={sides}")]);
    if !job.is_photo_sheet() {
        args.extend(["-o".into(), "fit-to-page".into()]);
    }
    match job.orientation.as_str() {
        "landscape" => args.extend(["-o".into(), "landscape".into()]),
        "portrait" => args.extend(["-o".into(), "portrait".into()]),
        _ => {}
    }
    if let Some(range) = job.clean_page_range() {
        args.extend(["-P".into(), range]);
    }
    args.push("--".into());
    args.push(file.to_string_lossy().into_owned());
    args
}

/// Dry-run file name (§9.6): `job{id}_token{n}_{paper}_{copies}x_{color}.pdf`.
pub fn dry_run_name(job: &Job) -> String {
    let paper: String = job.paper.chars().filter(|c| c.is_ascii_alphanumeric()).collect();
    format!(
        "job{}_token{}_{}_{}x_{}.pdf",
        job.id,
        job.token_no,
        paper,
        job.copies(),
        if job.color { "color" } else { "bw" }
    )
}

#[derive(Debug, Clone)]
pub enum Printer {
    /// Copy files to this folder instead of printing.
    DryRun(PathBuf),
    /// SumatraPDF on Windows.
    Sumatra(PathBuf),
    /// CUPS `lp` on Linux/macOS.
    Cups,
}

impl Printer {
    /// The right backend for this OS. `sumatra` is the bundled SumatraPDF.exe.
    pub fn detect(dry_run_dir: Option<PathBuf>, sumatra: Option<PathBuf>) -> Printer {
        if let Some(dir) = dry_run_dir {
            return Printer::DryRun(dir);
        }
        if cfg!(windows) {
            return Printer::Sumatra(sumatra.unwrap_or_else(default_sumatra_path));
        }
        Printer::Cups
    }

    /// Print (or copy) one file. Blocks until the spooler accepted it.
    pub fn print(&self, job: &Job, file: &Path) -> Result<(), String> {
        match self {
            Printer::DryRun(dir) => {
                std::fs::create_dir_all(dir).map_err(|e| e.to_string())?;
                std::fs::copy(file, dir.join(dry_run_name(job))).map_err(|e| e.to_string())?;
                Ok(())
            }
            Printer::Sumatra(exe) => run(exe.as_os_str(), &sumatra_args(job, file)),
            Printer::Cups => run("lp".as_ref(), &lp_args(job, file)),
        }
    }
}

fn run(program: &std::ffi::OsStr, args: &[String]) -> Result<(), String> {
    let mut cmd = Command::new(program);
    cmd.args(args);
    hide_window(&mut cmd);
    let out = cmd.output().map_err(|e| format!("{}: {e}", program.to_string_lossy()))?;
    if out.status.success() {
        Ok(())
    } else {
        let msg = String::from_utf8_lossy(&out.stderr).trim().to_string();
        Err(if msg.is_empty() {
            format!("exit status {}", out.status)
        } else {
            msg
        })
    }
}

/// No console window flashes on Windows.
pub fn hide_window(cmd: &mut Command) {
    #[cfg(windows)]
    {
        use std::os::windows::process::CommandExt;
        cmd.creation_flags(0x0800_0000); // CREATE_NO_WINDOW
    }
    #[cfg(not(windows))]
    let _ = cmd;
}

/// SumatraPDF.exe next to the agent executable (bundled by the installer).
pub fn default_sumatra_path() -> PathBuf {
    std::env::current_exe()
        .ok()
        .and_then(|p| p.parent().map(|d| d.join("SumatraPDF.exe")))
        .unwrap_or_else(|| PathBuf::from("SumatraPDF.exe"))
}

/// The Windows "Printing preferences" dialog of a printer (`None`: the default printer),
/// where the shop picks paper type and quality: SumatraPDF cannot set those itself, so a
/// photo printer keeps Glossy / High there and a document printer Plain / Normal.
/// Returns at once; the dialog stays open on its own.
pub fn open_printer_preferences(printer: Option<&str>) -> Result<(), String> {
    if !cfg!(windows) {
        return Err("Only on Windows".into());
    }
    let name = match printer.map(str::trim).filter(|p| !p.is_empty()) {
        Some(name) => name.to_string(),
        None => default_printer().ok_or("No default printer")?,
    };
    let mut cmd = Command::new("rundll32");
    cmd.args(printui_args(&name));
    cmd.spawn().map(|_| ()).map_err(|e| e.to_string())
}

/// `printui.dll` arguments: `/e` opens Printing preferences, `/n` names the printer.
pub fn printui_args(printer: &str) -> Vec<String> {
    vec!["printui.dll,PrintUIEntry".into(), "/e".into(), "/n".into(), printer.to_string()]
}

/// Windows settings page where a printer can be added again under another name.
pub fn open_printer_settings() -> Result<(), String> {
    if !cfg!(windows) {
        return Err("Only on Windows".into());
    }
    Command::new("explorer").arg("ms-settings:printers").spawn().map(|_| ()).map_err(|e| e.to_string())
}

fn default_printer() -> Option<String> {
    let mut cmd = Command::new("powershell");
    cmd.args([
        "-NoProfile",
        "-NonInteractive",
        "-Command",
        "(Get-CimInstance Win32_Printer -Filter 'Default=TRUE').Name",
    ]);
    hide_window(&mut cmd);
    let out = cmd.output().ok().filter(|o| o.status.success())?;
    parse_printer_list(&String::from_utf8_lossy(&out.stdout)).into_iter().next()
}

/// Installed printer names, for the heartbeat and the settings window.
pub fn list_printers() -> Vec<String> {
    let output = if cfg!(windows) {
        let mut cmd = Command::new("powershell");
        cmd.args([
            "-NoProfile",
            "-NonInteractive",
            "-Command",
            "Get-Printer | Select-Object -ExpandProperty Name",
        ]);
        hide_window(&mut cmd);
        cmd.output()
    } else {
        Command::new("lpstat").arg("-e").output()
    };
    match output {
        Ok(out) if out.status.success() => parse_printer_list(&String::from_utf8_lossy(&out.stdout)),
        _ => Vec::new(),
    }
}

pub fn parse_printer_list(text: &str) -> Vec<String> {
    text.lines()
        .map(str::trim)
        .filter(|l| !l.is_empty())
        .map(String::from)
        .take(50)
        .collect()
}

#[cfg(test)]
mod tests {
    use super::*;

    fn doc() -> Job {
        Job {
            id: 7,
            token_no: 12,
            job_type: JobType::Print,
            kind: JobKind::Document,
            download_url: "https://example.test/f".into(),
            sha256: None,
            file_name: None,
            page_range: None,
            copies: 2,
            color: false,
            duplex: true,
            paper: "A4".into(),
            scale: "fit".into(),
            orientation: "auto".into(),
            printer: Some("HP LaserJet".into()),
        }
    }

    fn photo() -> Job {
        Job {
            kind: JobKind::Photo,
            copies: 1,
            color: true,
            duplex: false,
            paper: "4R".into(),
            scale: "noscale".into(),
            printer: None,
            ..doc()
        }
    }

    #[test]
    fn sumatra_document_settings_match_the_spec_example() {
        assert_eq!(sumatra_settings(&doc()), "2x,monochrome,paper=A4,fit,duplexlong");
    }

    #[test]
    fn sumatra_adds_the_page_range_at_the_end() {
        let job = Job { copies: 1, duplex: false, page_range: Some("1-3,5".into()), ..doc() };
        assert_eq!(sumatra_settings(&job), "1x,monochrome,paper=A4,fit,simplex,1-3,5");
    }

    #[test]
    fn sumatra_photo_sheets_are_not_scaled_and_keep_printer_paper() {
        assert_eq!(sumatra_settings(&photo()), "1x,color,noscale,simplex");
    }

    #[test]
    fn sumatra_landscape_duplex_flips_on_the_short_edge() {
        let job = Job { orientation: "landscape".into(), paper: "Legal".into(), ..doc() };
        assert_eq!(sumatra_settings(&job), "2x,monochrome,paper=legal,fit,duplexshort");
    }

    #[test]
    fn sumatra_args_use_named_or_default_printer() {
        let f = Path::new("C:\\temp\\job7.pdf");
        assert_eq!(
            sumatra_args(&doc(), f),
            vec![
                "-print-to",
                "HP LaserJet",
                "-print-settings",
                "2x,monochrome,paper=A4,fit,duplexlong",
                "-silent",
                "C:\\temp\\job7.pdf"
            ]
        );
        let args = sumatra_args(&photo(), f);
        assert_eq!(args[0], "-print-to-default");
        assert_eq!(args[1], "-print-settings");
    }

    #[test]
    fn blank_printer_name_means_default() {
        let job = Job { printer: Some("  ".into()), ..doc() };
        assert_eq!(sumatra_args(&job, Path::new("a.pdf"))[0], "-print-to-default");
        assert!(!lp_args(&job, Path::new("a.pdf")).contains(&"-d".to_string()));
    }

    #[test]
    fn lp_document_args_match_the_spec() {
        let job = Job { duplex: false, ..doc() };
        assert_eq!(
            lp_args(&job, Path::new("/tmp/job7.pdf")),
            vec![
                "-d",
                "HP LaserJet",
                "-n",
                "2",
                "-o",
                "media=A4",
                "-o",
                "print-color-mode=monochrome",
                "-o",
                "sides=one-sided",
                "-o",
                "fit-to-page",
                "--",
                "/tmp/job7.pdf"
            ]
        );
    }

    #[test]
    fn lp_page_range_duplex_and_photo_paper() {
        let job = Job { page_range: Some("2-4".into()), ..doc() };
        let args = lp_args(&job, Path::new("/tmp/a.pdf"));
        assert!(args.windows(2).any(|w| w == ["-P", "2-4"]));
        assert!(args.contains(&"sides=two-sided-long-edge".to_string()));

        let args = lp_args(&photo(), Path::new("/tmp/p.pdf"));
        assert!(args.contains(&"media=4x6".to_string()));
        assert!(args.contains(&"print-color-mode=color".to_string()));
        assert!(!args.contains(&"fit-to-page".to_string()));
    }

    #[test]
    fn page_ranges_cannot_inject_arguments() {
        let job = Job { page_range: Some(" 1-3 , 5, 7 -silent,8-,x".into()), ..doc() };
        assert_eq!(job.clean_page_range().as_deref(), Some("1-3,5"));
        let job = Job { page_range: Some("1-3\" -print-to evil".into()), ..doc() };
        assert_eq!(job.clean_page_range(), None);
        let job = Job { page_range: Some(" ".into()), ..doc() };
        assert_eq!(job.clean_page_range(), None);
        assert_eq!(sumatra_settings(&Job { duplex: false, ..job }), "2x,monochrome,paper=A4,fit,simplex");
    }

    #[test]
    fn a_file_name_starting_with_a_dash_is_not_an_lp_option() {
        let args = lp_args(&doc(), Path::new("-o evil.pdf"));
        let n = args.len();
        assert_eq!(args[n - 2], "--");
        assert_eq!(args[n - 1], "-o evil.pdf");
    }

    #[test]
    fn copies_are_clamped() {
        let job = Job { copies: 0, ..doc() };
        assert!(sumatra_settings(&job).starts_with("1x,"));
        let job = Job { copies: 5000, ..doc() };
        assert!(sumatra_settings(&job).starts_with("999x,"));
    }

    #[test]
    fn dry_run_names_follow_the_spec() {
        assert_eq!(dry_run_name(&doc()), "job7_token12_A4_2x_bw.pdf");
        assert_eq!(dry_run_name(&photo()), "job7_token12_4R_1x_color.pdf");
    }

    #[test]
    fn dry_run_copies_the_file() {
        let dir = tempfile::tempdir().unwrap();
        let src = dir.path().join("in.pdf");
        std::fs::write(&src, b"%PDF-1.4").unwrap();
        let out = dir.path().join("out");
        Printer::DryRun(out.clone()).print(&doc(), &src).unwrap();
        assert_eq!(std::fs::read(out.join("job7_token12_A4_2x_bw.pdf")).unwrap(), b"%PDF-1.4");
    }

    #[test]
    fn job_json_from_the_server_parses() {
        let json = r#"{"id":3,"token_no":5,"type":"print","kind":"photo","page_range":null,
            "download_url":"http://x/api/agent/jobs/3/file","sha256":"ab","copies":1,"color":true,
            "duplex":false,"paper":"4R","scale":"noscale","orientation":"auto","printer":null}"#;
        let job: Job = serde_json::from_str(json).unwrap();
        assert_eq!(job.kind, JobKind::Photo);
        assert_eq!(job.job_type, JobType::Print);

        let convert = r#"{"id":4,"token_no":5,"type":"convert","kind":"document","file_name":"a.docx",
            "download_url":"http://x/f","sha256":null}"#;
        let job: Job = serde_json::from_str(convert).unwrap();
        assert_eq!(job.job_type, JobType::Convert);
        assert_eq!(job.copies, 1);
    }

    #[test]
    fn printui_gets_the_printer_name_as_one_argument() {
        assert_eq!(printui_args("Epson L3250 (Photo)"), vec!["printui.dll,PrintUIEntry", "/e", "/n", "Epson L3250 (Photo)"]);
    }

    #[test]
    fn printer_lists_are_trimmed() {
        assert_eq!(parse_printer_list("HP\r\n\n  Canon G2010 \n"), vec!["HP", "Canon G2010"]);
    }
}
