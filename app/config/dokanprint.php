<?php

return [
    // Where signal files are written and the URL prefix they are served from (§3.1-4).
    'signal_dir' => env('DOKANPRINT_SIGNAL_DIR') ?: public_path('sig'),
    'signal_url' => env('DOKANPRINT_SIGNAL_URL', '/sig'),
    'signal_poll_seconds' => 3,

    // Push (docs/push-cloudflare.md): the Cloudflare Worker in /push tells agents and
    // dashboards at once that the signal file changed. Empty = they poll it every 3 seconds.
    'push' => [
        'url' => env('DOKANPRINT_PUSH_URL'),
        'secret' => env('DOKANPRINT_PUSH_SECRET'),
    ],

    // Chunked uploads (§3.1-5).
    'chunk_bytes' => 2 * 1024 * 1024,
    'upload_ttl_minutes' => 120,
    // Disk space for uploads that are not part of an order yet. "visitor" is one IP address,
    // which a whole shop's Wi-Fi can share.
    'waiting_uploads_mb' => ['visitor' => 1024, 'shop' => 3072, 'total' => 20480],
    'default_max_file_mb' => 20,

    // Fallback when the settings table has no value (§11.6).
    'file_retention_hours' => 24,

    // Photo engine fallback: max image long side accepted from the browser.
    'max_photo_long_side' => 2400,

    // Device pairing (§8.6).
    'pairing_code_minutes' => 10,
    'device_online_seconds' => 120,
    'claim_timeout_seconds' => 120,
    'max_print_attempts' => 3,

    // Agent download (§11.6) — overridable from settings.
    'agent_manifest' => public_path('agent/latest.json'),
    'agent_download_url' => env('DOKANPRINT_AGENT_URL') ?: rtrim((string) env('APP_URL', 'http://localhost'), '/').'/agent/DokanPrint-Agent-Setup.exe',

    // Cloudflare Turnstile (§15) — disabled when no secret is set.
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET'),
    ],

    // Photo sheet layout (§6.4).
    'sheet_margin_mm' => 2.0,
    'sheet_gap_mm' => 2.0,
    // White edge between the cut line and the picture, as studios here print them. It lies
    // inside the cut size, so a passport photo is still 35×45 mm. Keyed by preset slug;
    // visa photos have none: embassies measure the head in the whole photo.
    'photo_border_mm' => [
        'bd-passport' => 1.5,
        'stamp' => 1.0,
    ],
];
