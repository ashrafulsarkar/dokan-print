//! A one-page test PDF made by hand (no PDF library needed): text + a 50 mm square to
//! check the printer's scaling.

pub fn pdf(shop: &str, printer: &str) -> Vec<u8> {
    let ascii = |s: &str| -> String {
        s.chars()
            .map(|c| if c.is_ascii_graphic() || c == ' ' { c } else { '?' })
            .filter(|c| *c != '(' && *c != ')' && *c != '\\')
            .collect()
    };
    let when = chrono::Local::now().format("%Y-%m-%d %H:%M").to_string();
    // 50 mm = 141.73 pt.
    let content = format!(
        "BT /F1 28 Tf 72 760 Td (DokanPrint test page) Tj ET\n\
         BT /F1 12 Tf 72 730 Td (Shop: {}) Tj ET\n\
         BT /F1 12 Tf 72 712 Td (Printer: {}) Tj ET\n\
         BT /F1 12 Tf 72 694 Td (Printed: {when}) Tj ET\n\
         BT /F1 10 Tf 72 676 Td (The square below must measure exactly 50 mm.) Tj ET\n\
         1 w 72 520 141.73 141.73 re S\n",
        ascii(shop),
        ascii(printer)
    );
    let objects = [
        "<< /Type /Catalog /Pages 2 0 R >>".to_string(),
        "<< /Type /Pages /Kids [3 0 R] /Count 1 >>".to_string(),
        "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>".to_string(),
        "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>".to_string(),
        format!("<< /Length {} >>\nstream\n{}endstream", content.len(), content),
    ];
    let mut out = b"%PDF-1.4\n".to_vec();
    let mut offsets = Vec::new();
    for (i, body) in objects.iter().enumerate() {
        offsets.push(out.len());
        out.extend_from_slice(format!("{} 0 obj\n{}\nendobj\n", i + 1, body).as_bytes());
    }
    let xref = out.len();
    out.extend_from_slice(format!("xref\n0 {}\n0000000000 65535 f \n", objects.len() + 1).as_bytes());
    for o in offsets {
        out.extend_from_slice(format!("{o:010} 00000 n \n").as_bytes());
    }
    out.extend_from_slice(
        format!("trailer\n<< /Size {} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n", objects.len() + 1).as_bytes(),
    );
    out
}

#[cfg(test)]
mod tests {
    #[test]
    fn test_page_is_a_readable_one_page_pdf() {
        let dir = std::env::temp_dir().join(format!("dp-testpage-{}", std::process::id()));
        std::fs::create_dir_all(&dir).unwrap();
        let path = dir.join("t.pdf");
        std::fs::write(&path, super::pdf("রহিম (Shop)", "HP \\ LaserJet")).unwrap();
        assert_eq!(dokanprint_agent::convert::page_count(&path).unwrap(), 1);
        std::fs::remove_dir_all(dir).unwrap();
    }
}
