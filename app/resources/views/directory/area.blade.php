@extends('directory.layout', [
    'pageTitle' => __('directory.shops_in', ['area' => $title]),
    'description' => __('directory.meta', ['area' => $title]),
])

@push('head')
    @foreach ($shops as $s)
        @include('directory._jsonld', ['s' => $s])
    @endforeach
@endpush

@section('content')
    <nav class="text-sm text-slate-500">
        <a href="{{ route('directory.index') }}" class="underline">{{ __('directory.title') }}</a>
        @if ($upazila)
            › <a href="{{ route('directory.district', $district) }}" class="underline">{{ \App\Support\Areas::districtName($district) }}</a>
        @endif
    </nav>
    <h1 class="text-2xl font-bold">{{ __('directory.shops_in', ['area' => $title]) }}</h1>
    <p class="text-slate-600">{{ __('directory.how') }}</p>

    @if ($upazilas)
        <ul class="flex flex-wrap gap-2 text-sm">
            @foreach ($upazilas as $slug => $u)
                <li><a href="{{ route('directory.upazila', [$district, $slug]) }}" class="inline-block rounded-full border bg-white px-3 py-1">{{ $u['name'] }} ({{ $u['count'] }})</a></li>
            @endforeach
        </ul>
    @endif

    <p class="font-semibold">{{ trans_choice('directory.count', $shops->count(), ['count' => $shops->count()]) }}</p>
    @if ($shops->isEmpty())
        <p class="rounded-lg border bg-white p-6 text-center text-slate-500">{{ __('directory.none') }}</p>
    @endif
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($shops as $s)
            @include('directory._card', ['s' => $s])
        @endforeach
    </div>
@endsection
