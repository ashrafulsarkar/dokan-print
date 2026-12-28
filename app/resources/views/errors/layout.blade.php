{{-- One look for every error page. No session or database here: an unknown address has no
     session, and a broken database must not break this page too. --}}
@php
    $message = $code === 403 ? $exception->getMessage() : '';
    // Laravel's own English words, not a reason of ours.
    $message = in_array($message, ['', 'Forbidden', 'This action is unauthorized.'], true) ? __("errors.$code.text") : $message;
    $back = request()->headers->get('referer');
    $back = $back && parse_url($back, PHP_URL_HOST) === request()->getHost() && $back !== request()->fullUrl() ? $back : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0f766e">
    <title>{{ __("errors.$code.title") }} - {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-dvh flex-col bg-slate-50 font-sans text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex h-16 max-w-6xl items-center px-4">
            <a href="/" class="flex items-center gap-2.5 text-lg font-bold tracking-tight">
                <img src="/icons/icon-192.png" alt="" class="size-9 rounded-xl shadow-sm">
                {{ config('app.name') }}
            </a>
        </div>
    </header>
    <main class="mx-auto flex w-full max-w-xl flex-1 flex-col items-center justify-center px-4 py-12 text-center">
        {{-- A printer that printed the error's number. --}}
        <svg viewBox="0 0 240 200" class="w-56 sm:w-64" role="img" aria-label="{{ $code }}">
            <ellipse cx="120" cy="190" rx="92" ry="7" fill="#e2e8f0"/>
            <path d="M72 18h96v50H72z" fill="#ccfbf1"/>
            <rect x="24" y="56" width="192" height="84" rx="16" fill="#0f766e"/>
            <circle cx="194" cy="78" r="5" fill="#fbbf24"/>
            <rect x="44" y="74" width="44" height="8" rx="4" fill="#5eead4"/>
            <rect x="50" y="104" width="140" height="12" rx="6" fill="#134e4a"/>
            <path d="M62 110h116v70l-9.7-7-9.6 7-9.7-7-9.7 7-9.6-7-9.7 7-9.7-7-9.6 7-9.7-7-9.7 7-9.6-7-9.7 7z" fill="#fff" stroke="#cbd5e1" stroke-width="1.5"/>
            <text x="120" y="156" text-anchor="middle" font-size="36" font-weight="700" fill="#0f172a" font-family="inherit">{{ $code }}</text>
        </svg>
        <h1 class="mt-8 text-2xl font-bold sm:text-3xl">{{ __("errors.$code.title") }}</h1>
        <p class="mt-3 leading-relaxed text-slate-600 sm:text-lg">{{ $message }}</p>
        @if ($code === 404 && request()->is('s/*', 'shop/*'))
            <p class="mt-2 leading-relaxed text-slate-600">{{ __('errors.shop_link') }}</p>
        @endif
        <div class="mt-8 flex w-full flex-col justify-center gap-3 sm:w-auto sm:flex-row">
            <a href="/" class="inline-flex h-12 items-center justify-center rounded-xl bg-teal-700 px-6 font-semibold text-white hover:bg-teal-800">{{ __('errors.home') }}</a>
            @if ($back)
                <a href="{{ $back }}" class="inline-flex h-12 items-center justify-center rounded-xl border border-slate-300 bg-white px-6 font-medium hover:bg-slate-50">{{ __('errors.back') }}</a>
            @elseif ($code === 404)
                <a href="/shops" class="inline-flex h-12 items-center justify-center rounded-xl border border-slate-300 bg-white px-6 font-medium hover:bg-slate-50">{{ __('errors.shops') }}</a>
            @endif
        </div>
        @if (app()->getLocale() === 'bn')
            {{-- The language someone chose is not known at an unknown address. --}}
            <p class="mt-8 text-sm text-slate-500" lang="en">{{ __("errors.$code.title", [], 'en') }}</p>
        @endif
    </main>
</body>
</html>
