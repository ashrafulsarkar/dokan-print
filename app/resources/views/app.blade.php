<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/icons/apple-180.png">
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#0f766e">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ isset($meta) ? $meta['title'].' - ' : '' }}{{ config('app.name', 'Laravel') }}</title>
            @isset($meta)
                {{-- data-inertia: SiteHead.vue takes these over by the same keys. --}}
                <meta name="description" content="{{ $meta['description'] }}" data-inertia="description">
                <link rel="canonical" href="{{ $meta['canonical'] }}" data-inertia="canonical">
                @if ($meta['noindex'])
                    <meta name="robots" content="noindex" data-inertia="robots">
                @endif
            @endisset
        </x-inertia::head>
        @isset($meta)
            {{-- What Facebook, WhatsApp and Messenger show for a shared link; they run no JavaScript. --}}
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="{{ config('app.name') }}">
            <meta property="og:title" content="{{ $meta['title'] }}">
            <meta property="og:description" content="{{ $meta['description'] }}">
            <meta property="og:url" content="{{ $meta['canonical'] }}">
            <meta property="og:image" content="{{ url('/icons/icon-512.png') }}">
            <meta property="og:locale" content="{{ app()->getLocale() === 'bn' ? 'bn_BD' : 'en_US' }}">
        @endisset
        @isset($jsonLd)
            <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
        @endisset
    </head>
    <body class="font-sans antialiased">
        @isset($staticHtml)
            {{-- The page's words for readers without JavaScript (search engines, AI agents). With
                 JavaScript it is hidden from the start, and Vue replaces it when it mounts. --}}
            <style>
                .js .static-page { display: none }
                .static-page { max-width: 48rem; margin: 0 auto; padding: 2rem 1rem; line-height: 1.6 }
                .static-page h1 { font-size: 1.75rem; font-weight: 700 }
                .static-page h2 { font-size: 1.35rem; font-weight: 700; margin-top: 2rem }
                .static-page h3 { font-weight: 600; margin-top: 1rem }
                .static-page p { margin: .5rem 0 }
                .static-page ul, .static-page ol { padding-left: 1.5rem; list-style: disc }
                .static-page ol { list-style: decimal }
                .static-page a { color: #0f766e; text-decoration: underline }
            </style>
            <script>document.documentElement.classList.add('js');</script>
            <script data-page="app" type="application/json">{!! json_encode($page, JSON_HEX_TAG) !!}</script>
            <div id="app"><main class="static-page">{!! $staticHtml !!}</main></div>
            @include('site._webmcp')
        @else
            <x-inertia::app />
        @endisset
    </body>
</html>
