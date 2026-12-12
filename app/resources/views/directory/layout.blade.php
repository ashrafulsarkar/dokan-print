<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }} - DokanPrint</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $canonical }}">
    @if (! empty($noindex))
        <meta name="robots" content="noindex">
    @endif
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <link rel="icon" href="/favicon.ico" sizes="any">
    @fonts
    @vite(['resources/css/app.css'])
    @stack('head')
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    <header class="flex items-center justify-between px-4 py-3">
        <a href="{{ route('directory.index') }}" class="text-lg font-bold text-teal-800">DokanPrint</a>
        <a href="{{ route('pricing') }}" class="text-sm text-slate-600 underline">{{ __('directory.for_shops') }}</a>
    </header>
    <main class="mx-auto max-w-5xl space-y-5 px-4 pb-12">
        @yield('content')
    </main>
</body>
</html>
