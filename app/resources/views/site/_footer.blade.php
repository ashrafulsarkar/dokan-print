@php
    $contact ??= \App\Support\SiteInfo::contact();
    $legalName ??= \App\Support\SiteInfo::legalName();
    $year = app()->getLocale() === 'bn' ? \App\Support\Money::bnDigits(date('Y')) : date('Y');
@endphp
<footer class="bg-slate-950 text-slate-400">
    <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:grid-cols-2 lg:grid-cols-4">
        <div class="space-y-3">
            <a href="{{ route('home') }}" class="flex items-center gap-2 text-lg font-bold text-white">
                <img src="/icons/icon-192.png" alt="" class="size-9 rounded-xl">{{ config('app.name') }}
            </a>
            <p class="text-sm leading-relaxed text-slate-400">{{ __('site.footer.blurb') }}</p>
        </div>
        <div>
            <h2 class="mb-3 text-sm font-semibold text-white">{{ __('site.footer.product') }}</h2>
            <ul class="space-y-2 text-sm">
                <li><a class="hover:text-white" href="{{ route('site.features') }}">{{ __('site.nav.features') }}</a></li>
                <li><a class="hover:text-white" href="{{ route('pricing') }}">{{ __('site.nav.pricing') }}</a></li>
                <li><a class="hover:text-white" href="{{ route('directory.index') }}">{{ __('site.nav.shops') }}</a></li>
                <li><a class="hover:text-white" href="{{ route('site.faq') }}">{{ __('site.nav.faq') }}</a></li>
            </ul>
        </div>
        <div>
            <h2 class="mb-3 text-sm font-semibold text-white">{{ __('site.footer.company') }}</h2>
            <ul class="space-y-2 text-sm">
                <li><a class="hover:text-white" href="{{ route('site.about') }}">{{ __('site.nav.about') }}</a></li>
                <li><a class="hover:text-white" href="{{ route('site.contact') }}">{{ __('site.nav.contact') }}</a></li>
                <li><a class="hover:text-white" href="{{ route('site.privacy') }}">{{ __('site.nav.privacy') }}</a></li>
                <li><a class="hover:text-white" href="{{ route('site.terms') }}">{{ __('site.nav.terms') }}</a></li>
                <li><a class="hover:text-white" href="{{ route('site.refund') }}">{{ __('site.nav.refund') }}</a></li>
            </ul>
        </div>
        <div>
            <h2 class="mb-3 text-sm font-semibold text-white">{{ __('site.nav.contact') }}</h2>
            @if ($contact)
                <ul class="space-y-2 text-sm" data-test="footer-contact">
                    @foreach ($contact as $key => $item)
                        <li>
                            <span class="text-slate-500">{{ __("site.contact.labels.{$key}") }}:</span>
                            @if ($item['href'])
                                <a class="break-words hover:text-white" href="{{ $item['href'] }}" @if (str_starts_with($item['href'], 'https://')) target="_blank" rel="noopener" @endif>{{ $item['text'] }}</a>
                            @else
                                <span class="break-words">{{ $item['text'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-sm text-slate-400">{{ __('site.contact.none') }}</p>
            @endif
        </div>
    </div>
    <div class="border-t border-slate-800">
        <p class="mx-auto max-w-6xl px-4 py-4 text-center text-xs text-slate-500">© {{ $year }} {{ $legalName }}. {{ __('site.footer.rights') }}</p>
    </div>
</footer>
