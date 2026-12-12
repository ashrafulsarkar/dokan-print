{{-- Compact: small type, contact line under the name; fits more on one page. --}}
@include('cv._style')
<style> body { font-size: 9.5pt; } h3 { font-size: 10.5pt; margin: 3.5mm 0 1.5mm; text-transform: uppercase; letter-spacing: 0.3mm; } </style>
<div style="padding: 0 12mm">
    <table style="width:100%"><tr>
        <td style="vertical-align:bottom">
            <div style="font-size:17pt;font-weight:bold;color:#1e3a8a">{{ $cv['name'] }}</div>
            @if (filled($cv['title'] ?? null))<div style="color:#444">{{ $cv['title'] }}</div>@endif
        </td>
        @if ($photo)<td style="width:24mm;text-align:right"><img src="{{ $photo }}" style="width:22mm;height:29mm"></td>@endif
    </tr></table>
    <div class="muted" style="border-top:0.4mm solid #1e3a8a;border-bottom:0.4mm solid #1e3a8a;padding:1.2mm 0;margin-top:2mm">
        @if (filled($cv['phone'] ?? null)){{ $cv['phone'] }}@endif
        @if (filled($cv['email'] ?? null)) | {{ $cv['email'] }}@endif
        @if (filled($cv['address'] ?? null)) | {{ $cv['address'] }}@endif
    </div>
    @include('cv._sections', ['accent' => '#1e3a8a', 'rule' => ''])
</div>
