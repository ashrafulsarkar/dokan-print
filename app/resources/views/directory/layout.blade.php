<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('site._head')
    @stack('head')
</head>
<body class="flex min-h-screen flex-col bg-slate-50 font-sans text-slate-900 antialiased">
    @include('site._header')
    <main class="mx-auto w-full max-w-5xl flex-1 space-y-5 px-4 pt-6 pb-12">
        @yield('content')
    </main>
    @include('site._footer')
</body>
</html>
