{{-- One shop card (§5.6). --}}
<article class="flex flex-col gap-2 rounded-xl border bg-white p-4 {{ $s['featured'] ? 'border-2 border-amber-400' : '' }}" data-test="shop-card" data-slug="{{ $s['slug'] }}">
    <div class="flex items-start gap-3">
        @if ($s['logo_url'])
            <img src="{{ $s['logo_url'] }}" alt="" class="size-12 rounded object-cover" loading="lazy">
        @endif
        <div class="min-w-0 flex-1">
            <{{ $heading ?? 'h3' }} class="font-semibold"><a href="{{ $s['page_url'] }}" class="hover:underline">{{ $s['name'] }}</a></{{ $heading ?? 'h3' }}>
            <p class="text-sm text-slate-600">{{ collect([$s['upazila'], $s['district_name']])->filter()->join(', ') }}</p>
        </div>
        @if ($s['featured'])
            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900">{{ __('directory.featured') }}</span>
        @endif
    </div>
    <p class="flex flex-wrap gap-2 text-xs">
        <span class="rounded-full px-2 py-0.5 {{ $s['is_open'] ? 'bg-teal-100 text-teal-900' : 'bg-slate-200 text-slate-700' }}">{{ $s['is_open'] ? __('directory.open') : __('directory.closed') }}</span>
        @if ($s['distance_km'] !== null)
            <span class="rounded-full bg-sky-100 px-2 py-0.5 text-sky-900" data-test="distance">{{ __('directory.km', ['km' => $s['distance_km']]) }}</span>
        @endif
        @foreach ($s['services'] as $svc)
            <span class="rounded-full border px-2 py-0.5">{{ __('directory.services.'.$svc) }}</span>
        @endforeach
    </p>
    @if ($s['photo_from'])
        <p class="text-sm">{{ __('directory.photo_from', ['price' => $s['photo_from']]) }}</p>
    @endif
    <div class="mt-auto flex gap-2 pt-1">
        <a href="{{ $s['upload_url'] }}" class="flex-1 rounded-lg bg-teal-700 py-2 text-center text-sm font-medium text-white">{{ __('directory.send') }}</a>
        @if ($s['maps_url'])
            <a href="{{ $s['maps_url'] }}" target="_blank" rel="noopener" class="rounded-lg border px-3 py-2 text-sm">{{ __('directory.directions') }}</a>
        @endif
    </div>
</article>
