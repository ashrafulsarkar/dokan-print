{{-- Modern: coloured band with name and photo, teal headings. --}}
@include('cv._style')
<div style="background:#0f766e;color:#fff;padding:8mm 14mm">
    <table style="width:100%;color:#fff"><tr>
        @if ($photo)<td style="width:34mm;vertical-align:middle"><img src="{{ $photo }}" style="width:30mm;height:40mm;border:0.8mm solid #fff"></td>@endif
        <td style="vertical-align:middle">
            <div style="font-size:22pt;font-weight:bold;color:#fff">{{ $cv['name'] }}</div>
            @if (filled($cv['title'] ?? null))<div style="font-size:12pt;color:#d1fae5">{{ $cv['title'] }}</div>@endif
            <div style="margin-top:2mm;font-size:10pt;color:#ecfdf5">
                @if (filled($cv['phone'] ?? null)){{ $cv['phone'] }}@endif
                @if (filled($cv['email'] ?? null)) · {{ $cv['email'] }}@endif
                @if (filled($cv['address'] ?? null))<br>{{ $cv['address'] }}@endif
            </div>
        </td>
    </tr></table>
</div>
<div style="padding: 0 14mm">
    @include('cv._sections', ['accent' => '#0f766e', 'rule' => 'border-bottom:0.6mm solid #99f6e4;'])
</div>
