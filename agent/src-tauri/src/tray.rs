//! System tray (§9.2): green = online, yellow = printing, red = no connection,
//! grey = not paired / paused.

use dokanprint_agent::worker::AgentState;
use tauri::image::Image;
use tauri::menu::{Menu, MenuItem, PredefinedMenuItem};
use tauri::tray::{MouseButton, MouseButtonState, TrayIconBuilder, TrayIconEvent};
use tauri::AppHandle;


pub const TRAY_ID: &str = "main";

const OPEN: &str = "open";
const COUNTER: &str = "counter";
const PAUSE: &str = "pause";
const QUIT: &str = "quit";

/// A filled 32×32 circle in the given colour (no icon files needed per state).
fn dot(rgb: [u8; 3]) -> Image<'static> {
    let size = 32u32;
    let mut rgba = Vec::with_capacity((size * size * 4) as usize);
    let c = (size as f32 - 1.0) / 2.0;
    for y in 0..size {
        for x in 0..size {
            let d = ((x as f32 - c).powi(2) + (y as f32 - c).powi(2)).sqrt();
            let alpha = ((c - d + 0.5).clamp(0.0, 1.0) * 255.0) as u8;
            rgba.extend_from_slice(&[rgb[0], rgb[1], rgb[2], alpha]);
        }
    }
    Image::new_owned(rgba, size, size)
}

fn look(paired: bool, s: &AgentState) -> ([u8; 3], &'static str) {
    match () {
        _ if !paired => ([148, 163, 184], "DokanPrint — যুক্ত নয়"),
        _ if s.paused => ([148, 163, 184], "DokanPrint — প্রিন্ট থামানো"),
        _ if !s.online => ([220, 38, 38], "DokanPrint — সংযোগ নেই"),
        _ if s.printing => ([234, 179, 8], "DokanPrint — প্রিন্ট হচ্ছে"),
        _ => ([22, 163, 74], "DokanPrint — চালু"),
    }
}

pub fn build(app: &AppHandle) -> tauri::Result<()> {
    let menu = Menu::with_items(
        app,
        &[
            &MenuItem::with_id(app, OPEN, "সেটিংস খুলুন", true, None::<&str>)?,
            &MenuItem::with_id(app, COUNTER, "কাউন্টার ফোল্ডার", true, None::<&str>)?,
            &MenuItem::with_id(app, PAUSE, "প্রিন্ট থামান / চালু করুন", true, None::<&str>)?,
            &PredefinedMenuItem::separator(app)?,
            &MenuItem::with_id(app, QUIT, "বন্ধ করুন", true, None::<&str>)?,
        ],
    )?;

    TrayIconBuilder::with_id(TRAY_ID)
        .icon(dot([148, 163, 184]))
        .tooltip("DokanPrint")
        .menu(&menu)
        .show_menu_on_left_click(false)
        .on_menu_event(|app, event| match event.id.as_ref() {
            OPEN => crate::show_main(app),
            COUNTER => crate::open_counter_folder_inner(app),
            PAUSE => crate::toggle_pause(app),
            QUIT => {
                crate::stop_worker(app);
                app.exit(0);
            }
            _ => {}
        })
        .on_tray_icon_event(|tray, event| {
            if let TrayIconEvent::Click { button: MouseButton::Left, button_state: MouseButtonState::Up, .. } = event {
                crate::show_main(tray.app_handle());
            }
        })
        .build(app)?;
    Ok(())
}

pub fn update(app: &AppHandle, paired: bool, state: &AgentState) {
    if let Some(tray) = app.tray_by_id(TRAY_ID) {
        let (rgb, tip) = look(paired, state);
        let _ = tray.set_icon(Some(dot(rgb)));
        let _ = tray.set_tooltip(Some(tip));
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn tray_colour_follows_state() {
        let online = AgentState { online: true, ..Default::default() };
        assert_eq!(look(true, &online).0, [22, 163, 74]);
        assert_eq!(look(true, &AgentState { printing: true, ..online.clone() }).0, [234, 179, 8]);
        assert_eq!(look(true, &AgentState::default()).0, [220, 38, 38]);
        assert_eq!(look(false, &online).0, [148, 163, 184]);
    }

    #[test]
    fn dot_is_32px_rgba() {
        let img = dot([1, 2, 3]);
        assert_eq!((img.width(), img.height(), img.rgba().len()), (32, 32, 32 * 32 * 4));
    }
}
