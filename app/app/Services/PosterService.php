<?php

namespace App\Services;

use App\Models\Shop;
use App\Support\Branding;
use App\Support\Money;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/**
 * QR code and A4/A5 posters (§8.5). Posters have Bangla text, so they use mPDF with the
 * Hind Siliguri font embedded (FPDF cannot shape Bangla conjuncts).
 */
class PosterService
{
    public function qrSvg(Shop $shop, int $size = 400): string
    {
        return $this->qrSvgFor($shop->uploadUrl(), $size);
    }

    public function qrSvgFor(string $url, int $size = 400): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($url);
    }

    public function pdf(Shop $shop, string $size = 'A4'): string
    {
        $mpdf = $this->mpdf($size);
        $qr = 'data:image/svg+xml;base64,'.base64_encode($this->qrSvg($shop, 600));
        $scale = $size === 'A5' ? 0.7 : 1.0;
        $px = fn (float $v) => round($v * $scale, 1);
        $brand = Branding::for($shop);
        $color = $brand['color'];
        $logo = '';

        if ($brand['logo_url'] && Storage::disk('local')->exists($shop->logo_path)) {
            $mime = Storage::disk('local')->mimeType($shop->logo_path) ?: 'image/png';
            $logo = '<div><img src="data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($shop->logo_path)).'" style="height:'.$px(28).'mm" /></div>';
        }

        $steps = collect([
            ['📱', __('poster.step1')],
            ['📤', __('poster.step2')],
            ['🖨️', __('poster.step3')],
        ])->map(fn ($s, $i) => '<td style="width:33%;text-align:center;padding:'.$px(4).'mm">'
            .'<div style="font-size:'.$px(30).'pt;font-weight:bold;color:'.$color.'">'.Money::bnDigits((string) ($i + 1)).'</div>'
            .'<div style="font-size:'.$px(15).'pt">'.e($s[1]).'</div></td>')->implode('');

        $html = '
        <div style="text-align:center;font-family:hindsiliguri">'.$logo.'
            <div style="font-size:'.$px(34).'pt;font-weight:bold;color:'.$color.'">'.e($shop->name).'</div>
            <div style="font-size:'.$px(18).'pt;color:#444;margin-top:'.$px(2).'mm">'.e(__('poster.tagline')).'</div>
            <div style="margin:'.$px(10).'mm 0"><img src="'.$qr.'" style="width:'.$px(110).'mm;height:'.$px(110).'mm" /></div>
            <table style="width:100%;border-collapse:collapse"><tr>'.$steps.'</tr></table>
            <div style="font-size:'.$px(12).'pt;color:#666;margin-top:'.$px(8).'mm">'.e($shop->uploadUrl()).'</div>
            <div style="font-size:'.$px(11).'pt;color:#888;margin-top:'.$px(3).'mm">'.e(__('poster.privacy')).'</div>'
            .($brand['powered_by'] ? '<div style="font-size:'.$px(9).'pt;color:#aaa;margin-top:'.$px(2).'mm">'.e(__('poster.powered_by', ['app' => config('app.name')])).'</div>' : '').'
        </div>';

        $mpdf->WriteHTML(self::clearDigits($html));

        return $mpdf->Output('', 'S');
    }

    /** An mPDF instance with the Bangla font registered. Shared by invoices and statements later. */
    public function mpdf(string $format = 'A4'): Mpdf
    {
        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fontData = (new FontVariables)->getDefaults()['fontdata'];
        $tmp = storage_path('framework/cache/mpdf');

        if (! is_dir($tmp)) {
            @mkdir($tmp, 0755, true);
        }

        return new Mpdf([
            'format' => $format,
            'tempDir' => $tmp,
            'fontDir' => array_merge($fontDirs, [resource_path('fonts')]),
            'fontdata' => $fontData + [
                'hindsiliguri' => [
                    'R' => 'HindSiliguri-Regular.ttf',
                    'B' => 'HindSiliguri-SemiBold.ttf',
                    'useOTL' => 0xFF,
                ],
                // Digits only (see clearDigits): Hind Siliguri's ১ and ২ are hard to read.
                // Anek Bangla's lookups are beyond mPDF, but digits need no shaping.
                'anekdigits' => [
                    'R' => 'AnekBangla-Regular.ttf',
                    'B' => 'AnekBangla-SemiBold.ttf',
                    'useOTL' => 0,
                ],
            ],
            'default_font' => 'hindsiliguri',
            'margin_top' => 15,
            'margin_bottom' => 15,
        ]);
    }

    /**
     * Wraps every run of Bangla digits (with , or . between them) in the Anek Bangla digit
     * font, the same digits the web app shows. Tags and <style> blocks are left alone.
     */
    public static function clearDigits(string $html): string
    {
        return preg_replace_callback(
            '/(<style\b.*?<\/style>|<[^>]*>)|([০-৯](?:[০-৯,.]*[০-৯])?)/us',
            fn (array $m) => $m[1] !== '' ? $m[1] : '<span style="font-family:anekdigits">'.$m[2].'</span>',
            $html,
        ) ?? $html;
    }
}
