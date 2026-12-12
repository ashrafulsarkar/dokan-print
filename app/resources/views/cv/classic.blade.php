{{-- Classic: centred name, black headings with a rule; the usual Bangladeshi job CV. --}}
@include('cv._style')
<div style="padding: 0 14mm">
    <table style="width:100%"><tr>
        <td style="vertical-align:top">
            <div style="font-size:20pt;font-weight:bold">{{ $cv['name'] }}</div>
            @if (filled($cv['title'] ?? null))<div style="font-size:11pt;color:#444">{{ $cv['title'] }}</div>@endif
            <div class="body" style="margin-top:2mm">
                @if (filled($cv['address'] ?? null)){{ $cv['address'] }}<br>@endif
                @if (filled($cv['phone'] ?? null)){{ $l('phone') }}: {{ $cv['phone'] }}@endif
                @if (filled($cv['email'] ?? null)) &nbsp; {{ $l('email') }}: {{ $cv['email'] }}@endif
            </div>
        </td>
        @if ($photo)<td style="width:32mm;text-align:right;vertical-align:top"><img src="{{ $photo }}" style="width:30mm;height:40mm;border:0.3mm solid #999"></td>@endif
    </tr></table>
    @include('cv._sections', ['accent' => '#111', 'rule' => 'border-bottom:0.4mm solid #333;'])
</div>
