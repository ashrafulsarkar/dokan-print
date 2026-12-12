{{-- Shared CV body. $accent = heading colour, $rule = heading underline style. --}}
@php
    $personal = collect(['father', 'mother', 'dob', 'nid', 'gender', 'religion', 'marital', 'nationality', 'permanent_address'])
        ->filter(fn ($k) => filled($cv[$k] ?? null));
@endphp

@if (filled($cv['objective'] ?? null))
    <h3 style="color:{{ $accent }};{{ $rule }}">{{ $l('objective') }}</h3>
    <p class="body">{!! nl2br(e($cv['objective'])) !!}</p>
@endif

@if ($cv['education'])
    <h3 style="color:{{ $accent }};{{ $rule }}">{{ $l('education') }}</h3>
    <table class="grid">
        <tr>
            <th>{{ $l('exam') }}</th><th>{{ $l('institute') }}</th><th>{{ $l('board') }}</th><th>{{ $l('year') }}</th><th>{{ $l('result') }}</th>
        </tr>
        @foreach ($cv['education'] as $e)
            <tr>
                <td>{{ $e['exam'] ?? '' }}</td><td>{{ $e['institute'] ?? '' }}</td><td>{{ $e['board'] ?? '' }}</td><td>{{ $e['year'] ?? '' }}</td><td>{{ $e['result'] ?? '' }}</td>
            </tr>
        @endforeach
    </table>
@endif

@if ($cv['experience'])
    <h3 style="color:{{ $accent }};{{ $rule }}">{{ $l('experience') }}</h3>
    @foreach ($cv['experience'] as $x)
        <p class="body"><b>{{ $x['title'] }}</b>@if (filled($x['org'] ?? null)) — {{ $x['org'] }}@endif
            @if (filled($x['from'] ?? null) || filled($x['to'] ?? null))
                <span class="muted">({{ $x['from'] ?? '' }} – {{ $x['to'] ?? '' }})</span>
            @endif
            @if (filled($x['details'] ?? null))<br>{!! nl2br(e($x['details'])) !!}@endif
        </p>
    @endforeach
@endif

@if (filled($cv['skills'] ?? null))
    <h3 style="color:{{ $accent }};{{ $rule }}">{{ $l('skills') }}</h3>
    <p class="body">{!! nl2br(e($cv['skills'])) !!}</p>
@endif

@if (filled($cv['languages'] ?? null))
    <h3 style="color:{{ $accent }};{{ $rule }}">{{ $l('languages') }}</h3>
    <p class="body">{{ $cv['languages'] }}</p>
@endif

@if ($personal->isNotEmpty())
    <h3 style="color:{{ $accent }};{{ $rule }}">{{ $l('personal') }}</h3>
    <table class="kv">
        @foreach ($personal as $k)
            <tr><td class="k">{{ $l($k) }}</td><td>: {{ $cv[$k] }}</td></tr>
        @endforeach
    </table>
@endif

@if ($cv['references'])
    <h3 style="color:{{ $accent }};{{ $rule }}">{{ $l('references') }}</h3>
    <table class="refs"><tr>
        @foreach ($cv['references'] as $r)
            <td><b>{{ $r['name'] }}</b>@if (filled($r['details'] ?? null))<br>{!! nl2br(e($r['details'])) !!}@endif</td>
        @endforeach
    </tr></table>
@endif

<p class="body muted" style="margin-top:8mm">{{ $l('declaration') }}</p>
<p class="body" style="margin-top:12mm">_______________________<br>{{ $l('signature') }}</p>
