<?php

namespace App\Services\Cv;

use App\Services\PosterService;
use App\Support\ImageSize;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Mpdf\HTMLParserMode;

/**
 * Turns the CV builder's fields into an A4 PDF (Phase 5): a Blade template → mPDF with
 * Hind Siliguri, so Bangla joins correctly. The photo is cropped to 3:4 and embedded;
 * it is never stored on its own.
 */
class CvRenderer
{
    public function __construct(private PosterService $posters) {}

    /** @param  array<string, mixed>  $cv */
    public function pdf(array $cv, ?UploadedFile $photo = null): string
    {
        $mpdf = $this->posters->mpdf('A4');
        $mpdf->SetTitle('CV - '.$cv['name']);
        $mpdf->SetMargins(0, 0, 10);
        $mpdf->SetAutoPageBreak(true, 12);

        $html = view('cv.'.$cv['template'], [
            'cv' => $this->clean($cv),
            'photo' => $photo ? $this->photo($photo) : null,
            'l' => fn (string $key) => __('cv.'.$key, [], $cv['language']),
        ])->render();

        $mpdf->WriteHTML(PosterService::clearDigits($html), HTMLParserMode::DEFAULT_MODE);

        return $mpdf->Output('', 'S');
    }

    public function filename(array $cv): string
    {
        $slug = trim(preg_replace('/[^A-Za-z0-9]+/', '-', Str::ascii($cv['name'])), '-');

        return 'CV-'.($slug ?: 'cv').'.pdf';
    }

    /** Empty rows out, so a template can test with `filled()`. */
    private function clean(array $cv): array
    {
        foreach (['education', 'experience', 'references'] as $list) {
            $cv[$list] = array_values(array_filter($cv[$list] ?? [], fn ($row) => is_array($row) && array_filter($row)));
        }

        return $cv;
    }

    /** Centre-crop to 3:4, at most 600×800, as a JPEG data URI. */
    private function photo(UploadedFile $file): ?string
    {
        $src = ImageSize::isDecodable($file->getRealPath())
            ? @imagecreatefromstring((string) file_get_contents($file->getRealPath()))
            : false;

        if (! $src) {
            return null;
        }

        [$w, $h] = [imagesx($src), imagesy($src)];
        $cropW = min($w, (int) round($h * 3 / 4));
        $cropH = min($h, (int) round($cropW * 4 / 3));
        $outW = min(600, $cropW);
        $outH = (int) round($outW * 4 / 3);

        $dst = imagecreatetruecolor($outW, $outH);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $cropW, 2), intdiv($h - $cropH, 2), $outW, $outH, $cropW, $cropH);

        ob_start();
        imagejpeg($dst, null, 88);
        $jpeg = (string) ob_get_clean();

        return 'data:image/jpeg;base64,'.base64_encode($jpeg);
    }
}
