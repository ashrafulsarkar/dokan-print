//! Word → PDF (§9.2): Microsoft Word via PowerShell COM first (Windows), then LibreOffice.

use crate::print::hide_window;
use std::path::{Path, PathBuf};
use std::process::Command;

pub const NO_CONVERTER: &str = "এই পিসিতে Word বা LibreOffice নেই";

/// Convert `input` (DOC/DOCX) to a PDF inside `out_dir`.
pub fn to_pdf(input: &Path, out_dir: &Path) -> Result<PathBuf, String> {
    std::fs::create_dir_all(out_dir).map_err(|e| e.to_string())?;
    let target = out_dir.join(format!(
        "{}.pdf",
        input.file_stem().map(|s| s.to_string_lossy().into_owned()).unwrap_or_else(|| "converted".into())
    ));

    if cfg!(windows) && word_com(input, &target).is_ok() && target.is_file() {
        return Ok(target);
    }

    if let Some(soffice) = find_soffice() {
        let mut cmd = Command::new(soffice);
        cmd.args(["--headless", "--norestore", "--convert-to", "pdf", "--outdir"])
            .arg(out_dir)
            .arg(input);
        hide_window(&mut cmd);
        let out = cmd.output().map_err(|e| e.to_string())?;
        if out.status.success() && target.is_file() {
            return Ok(target);
        }
        return Err(format!("LibreOffice: {}", String::from_utf8_lossy(&out.stderr).trim()));
    }

    Err(NO_CONVERTER.into())
}

/// PowerShell script for Word's ExportAsFixedFormat (17 = wdExportFormatPDF).
///
/// The file comes from an unknown customer and Word started over COM runs macros without
/// asking, so they are forced off (3 = msoAutomationSecurityForceDisable) before opening.
pub fn word_script(input: &Path, output: &Path) -> String {
    let q = |p: &Path| p.to_string_lossy().replace('\'', "''");
    format!(
        "$ErrorActionPreference='Stop'; $w = New-Object -ComObject Word.Application; $w.Visible = $false; \
         try {{ $w.AutomationSecurity = 3; $w.DisplayAlerts = 0; \
         $d = $w.Documents.Open('{}', $false, $true); $d.ExportAsFixedFormat('{}', 17); $d.Close($false) }} \
         finally {{ $w.Quit() }}",
        q(input),
        q(output)
    )
}

fn word_com(input: &Path, output: &Path) -> Result<(), String> {
    let mut cmd = Command::new("powershell");
    cmd.args(["-NoProfile", "-NonInteractive", "-ExecutionPolicy", "Bypass", "-Command", &word_script(input, output)]);
    hide_window(&mut cmd);
    let out = cmd.output().map_err(|e| e.to_string())?;
    if out.status.success() {
        Ok(())
    } else {
        Err(String::from_utf8_lossy(&out.stderr).into_owned())
    }
}

fn find_soffice() -> Option<PathBuf> {
    let names: &[&str] = if cfg!(windows) { &["soffice.exe"] } else { &["soffice", "libreoffice"] };
    if let Some(paths) = std::env::var_os("PATH") {
        for dir in std::env::split_paths(&paths) {
            for name in names {
                let p = dir.join(name);
                if p.is_file() {
                    return Some(p);
                }
            }
        }
    }
    let fixed: &[&str] = if cfg!(windows) {
        &["C:\\Program Files\\LibreOffice\\program\\soffice.exe", "C:\\Program Files (x86)\\LibreOffice\\program\\soffice.exe"]
    } else if cfg!(target_os = "macos") {
        &["/Applications/LibreOffice.app/Contents/MacOS/soffice"]
    } else {
        &[]
    };
    fixed.iter().map(PathBuf::from).find(|p| p.is_file())
}

/// Number of pages in a PDF.
pub fn page_count(pdf: &Path) -> Result<u32, String> {
    let doc = lopdf::Document::load(pdf).map_err(|e| e.to_string())?;
    Ok(doc.get_pages().len() as u32)
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn word_script_escapes_quotes_in_paths() {
        let s = word_script(Path::new("C:\\in\\O'Brien.docx"), Path::new("C:\\out\\a.pdf"));
        assert!(s.contains("Open('C:\\in\\O''Brien.docx'"));
        assert!(s.contains("ExportAsFixedFormat('C:\\out\\a.pdf', 17)"));
    }

    #[test]
    fn word_script_turns_macros_off_before_opening() {
        let s = word_script(Path::new("C:\\in\\a.doc"), Path::new("C:\\out\\a.pdf"));
        let off = s.find("$w.AutomationSecurity = 3;").expect("macros are forced off");
        assert!(off < s.find("Documents.Open").unwrap());
    }

    #[test]
    fn counts_pages() {
        use lopdf::dictionary;
        let mut doc = lopdf::Document::with_version("1.5");
        let pages_id = doc.new_object_id();
        let kids: Vec<lopdf::Object> = (0..3)
            .map(|_| doc.add_object(dictionary! { "Type" => "Page", "Parent" => pages_id }).into())
            .collect();
        doc.objects.insert(pages_id, dictionary! { "Type" => "Pages", "Kids" => kids, "Count" => 3 }.into());
        let catalog = doc.add_object(dictionary! { "Type" => "Catalog", "Pages" => pages_id });
        doc.trailer.set("Root", catalog);
        let dir = tempfile::tempdir().unwrap();
        let path = dir.path().join("a.pdf");
        doc.save(&path).unwrap();
        assert_eq!(page_count(&path).unwrap(), 3);
    }
}
