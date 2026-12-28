@php($area = collect([$shop['upazila'], $shop['district_name']])->filter()->join(', '))
@extends('directory.layout', [
    'pageTitle' => $shop['name'].($area ? ' — '.$area : ''),
    'description' => __('directory.meta', ['area' => $area ?: $shop['name']]),
])

@push('head')
    @include('directory._jsonld', ['s' => $shop])
@endpush

@section('content')
    <nav class="text-sm text-slate-500">
        <a href="{{ route('directory.index') }}" class="underline">{{ __('directory.title') }}</a>
        @if ($shop['district'])
            › <a href="{{ route('directory.district', $shop['district']) }}" class="underline">{{ $shop['district_name'] }}</a>
        @endif
        @if ($shop['district'] && $shop['upazila_slug'])
            › <a href="{{ route('directory.upazila', [$shop['district'], $shop['upazila_slug']]) }}" class="underline">{{ $shop['upazila'] }}</a>
        @endif
    </nav>
    <div class="max-w-xl space-y-4">
        @include('directory._card', ['s' => $shop, 'heading' => 'h1'])
        <dl class="space-y-2 rounded-xl border bg-white p-4 text-sm">
            @if ($shop['address'])
                <div><dt class="text-slate-500">{{ __('directory.address') }}</dt><dd>{{ $shop['address'] }}</dd></div>
            @endif
            @if ($shop['phone'])
                <div><dt class="text-slate-500">{{ __('directory.phone') }}</dt><dd><a href="tel:{{ $shop['phone'] }}" class="underline">{{ $shop['phone'] }}</a></dd></div>
            @endif
            @if ($shop['hours'])
                <div><dt class="text-slate-500">{{ __('directory.hours') }}</dt><dd>{{ $shop['hours'] }}</dd></div>
            @endif
        </dl>
        <p class="text-sm text-slate-600">{{ __('directory.how') }}</p>
    </div>
@endsection
