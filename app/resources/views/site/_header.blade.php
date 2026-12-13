@php
    $nav = [
        ['route' => 'home', 'label' => __('site.nav.home')],
        ['route' => 'site.features', 'label' => __('site.nav.features')],
        ['route' => 'pricing', 'label' => __('site.nav.pricing')],
        ['route' => 'directory.index', 'label' => __('site.nav.shops')],
        ['route' => 'site.faq', 'label' => __('site.nav.faq')],
        ['route' => 'site.contact', 'label' => __('site.nav.contact')],
    ];
    $other = app()->getLocale() === 'bn' ? 'en' : 'bn';
    $langUrl = request()->fullUrlWithQuery(['lang' => $other]);
    $user = auth()->user();
@endphp
<header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
    <div class="relative mx-auto flex max-w-6xl items-center gap-4 px-4 py-3 h-16">
        <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-2.5 text-lg font-bold tracking-tight text-slate-900">
            <img src="/icons/icon-192.png" alt="" class="size-9 rounded-xl shadow-sm">
            {{ config('app.name') }}
        </a>
        <nav class="hidden flex-1 items-center justify-center gap-1 text-sm lg:flex xl:absolute xl:left-1/2 xl:flex-none xl:-translate-x-1/2" aria-label="{{ __('site.nav.menu') }}">
            @foreach ($nav as $item)
                <a href="{{ route($item['route']) }}"
                   @class(['rounded-md px-3 py-2 hover:bg-slate-100', 'font-semibold text-teal-800' => request()->routeIs($item['route'])])>{{ $item['label'] }}</a>
            @endforeach
        </nav>
        <div class="ml-auto hidden items-center gap-2 text-sm lg:flex">
            <a href="{{ $langUrl }}" class="rounded-md px-2 py-2 text-slate-600 hover:bg-slate-100" hreflang="{{ $other }}" data-test="lang-switch">{{ __('site.nav.language') }}</a>
            @if ($user)
                <a href="{{ route('dashboard') }}" class="rounded-xl bg-teal-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-teal-700">{{ __('site.nav.dashboard') }}</a>
            @else
                <a href="{{ route('login') }}" class="rounded-md px-3 py-2 hover:bg-slate-100">{{ __('site.nav.login') }}</a>
                <a href="{{ route('register') }}" class="rounded-xl bg-teal-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-teal-700">{{ __('site.nav.start') }}</a>
            @endif
        </div>
        {{-- Phone menu without JavaScript --}}
        <details class="group relative ml-auto lg:hidden" data-test="mobile-menu">
            <summary class="flex cursor-pointer list-none items-center gap-1 rounded-md border border-slate-300 px-3 py-1.5 text-sm [&::-webkit-details-marker]:hidden">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                {{ __('site.nav.menu') }}
            </summary>
            <div class="absolute right-0 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-2 shadow-lg">
                @foreach ($nav as $item)
                    <a href="{{ route($item['route']) }}" class="block rounded-md px-3 py-2.5 hover:bg-slate-100">{{ $item['label'] }}</a>
                @endforeach
                <a href="{{ $langUrl }}" class="block rounded-md px-3 py-2.5 text-slate-600 hover:bg-slate-100" hreflang="{{ $other }}">{{ __('site.nav.language') }}</a>
                <div class="mt-2 grid gap-2 border-t border-slate-100 pt-2">
                    @if ($user)
                        <a href="{{ route('dashboard') }}" class="rounded-lg bg-teal-700 px-4 py-2.5 text-center font-medium text-white">{{ __('site.nav.dashboard') }}</a>
                    @else
                        <a href="{{ route('register') }}" class="rounded-lg bg-teal-700 px-4 py-2.5 text-center font-medium text-white">{{ __('site.nav.start') }}</a>
                        <a href="{{ route('login') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-center">{{ __('site.nav.login') }}</a>
                    @endif
                </div>
            </div>
        </details>
    </div>
</header>
