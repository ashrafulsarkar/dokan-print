@extends('directory.layout', [
    'pageTitle' => __('directory.title'),
    'description' => __('directory.intro'),
])

@section('content')
    <section class="space-y-3 pt-2 text-center">
        <h1 class="text-2xl font-bold">{{ __('directory.title') }}</h1>
        <p class="text-slate-600">{{ __('directory.intro') }}</p>
        <button type="button" id="near-me" class="rounded-lg bg-teal-700 px-5 py-2.5 font-medium text-white" data-test="near-me">📍 {{ __('directory.near_me') }}</button>
        <p id="near-status" class="text-sm text-slate-500" aria-live="polite">{{ __('directory.location_note') }}</p>
    </section>

    <form method="get" action="{{ route('directory.index') }}" class="flex flex-wrap gap-2 rounded-xl border bg-white p-3">
        <label class="min-w-36 flex-1 text-sm">{{ __('directory.district') }}
            <select name="district" id="district" class="mt-1 w-full rounded border px-2 py-2" data-test="district">
                <option value="">{{ __('directory.any') }}</option>
                @foreach (\App\Support\Areas::districts() as $slug => $d)
                    <option value="{{ $slug }}" @selected($district === $slug)>{{ $d[app()->getLocale()] ?? $d['en'] }}</option>
                @endforeach
            </select>
        </label>
        <label class="min-w-36 flex-1 text-sm">{{ __('directory.upazila') }}
            <select name="upazila" id="upazila" class="mt-1 w-full rounded border px-2 py-2">
                <option value="">{{ __('directory.any') }}</option>
                @foreach ($areas[$district]['upazilas'] ?? [] as $slug => $u)
                    <option value="{{ $slug }}" @selected($upazila === $slug)>{{ $u['name'] }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="self-end rounded bg-slate-800 px-5 py-2 text-white">{{ __('directory.search') }}</button>
    </form>

    @if ($near || $district)
        <section class="space-y-3">
            <h2 class="font-semibold">{{ trans_choice('directory.count', $shops->count(), ['count' => $shops->count()]) }}</h2>
            @if ($shops->isEmpty())
                <p class="rounded-lg border bg-white p-6 text-center text-slate-500">
                    {{ $near ? __('directory.none_near', ['km' => \App\Services\Directory\ShopDirectory::RADIUS_KM]) : __('directory.none') }}
                </p>
            @endif
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($shops as $s)
                    @include('directory._card', ['s' => $s])
                @endforeach
            </div>
        </section>
    @endif

    @if ($areas->isNotEmpty())
        <section class="space-y-2">
            <h2 class="font-semibold">{{ __('directory.all_districts') }}</h2>
            <ul class="flex flex-wrap gap-2 text-sm">
                @foreach ($areas as $slug => $a)
                    <li><a href="{{ route('directory.district', $slug) }}" class="inline-block rounded-full border bg-white px-3 py-1 hover:bg-teal-50">{{ $a['name'] }} ({{ $a['count'] }})</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    <script>
        // Upazila menu follows the district; only areas that have listed shops.
        (function () {
            const areas = @json($areas->map(fn ($a) => collect($a['upazilas'])->map(fn ($u) => $u['name'])));
            const district = document.getElementById('district');
            const upazila = document.getElementById('upazila');
            const any = @json(__('directory.any'));
            district.addEventListener('change', function () {
                upazila.innerHTML = '';
                upazila.add(new Option(any, ''));
                Object.entries(areas[district.value] || {}).forEach(function ([slug, name]) {
                    upazila.add(new Option(name, slug));
                });
            });

            // "আমার কাছের দোকান": the position goes only into this search's URL.
            const status = document.getElementById('near-status');
            document.getElementById('near-me').addEventListener('click', function () {
                if (!navigator.geolocation) {
                    status.textContent = @json(__('directory.location_denied'));
                    return;
                }
                status.textContent = @json(__('directory.locating'));
                navigator.geolocation.getCurrentPosition(function (pos) {
                    const url = new URL(@json(route('directory.index')));
                    url.searchParams.set('lat', pos.coords.latitude.toFixed(4));
                    url.searchParams.set('lng', pos.coords.longitude.toFixed(4));
                    location.href = url.toString();
                }, function () {
                    status.textContent = @json(__('directory.location_denied'));
                }, { timeout: 10000, maximumAge: 600000 });
            });
        })();
    </script>
@endsection
