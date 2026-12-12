<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f766e">
    <title>{{ __('ui.pwa.offline_title') }} - {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, 'Hind Siliguri', sans-serif; background: #f8fafc; color: #0f172a; }
        main { max-width: 22rem; padding: 2rem 1.5rem; text-align: center; }
        img { width: 72px; height: 72px; }
        h1 { font-size: 1.25rem; margin: 1rem 0 .5rem; }
        p { color: #475569; line-height: 1.6; margin: 0 0 1.5rem; }
        button { background: #0f766e; color: #fff; border: 0; border-radius: .5rem; padding: .75rem 1.5rem; font-size: 1rem; cursor: pointer; }
    </style>
</head>
<body>
    <main>
        <img src="/icons/icon-192.png" alt="">
        <h1>{{ __('ui.pwa.offline_title') }}</h1>
        <p>{{ __('ui.pwa.offline_body') }}</p>
        <button type="button" onclick="location.reload()">{{ __('ui.pwa.retry') }}</button>
    </main>
</body>
</html>
