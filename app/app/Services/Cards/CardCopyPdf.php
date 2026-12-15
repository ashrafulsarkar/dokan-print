<?php

namespace App\Services\Cards;

use FPDF;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * An ID-1 card copy (§7.1): the straightened sides — made in a browser, the customer's or
 * the shop's — laid out at real size (85.6 × 54 mm) in the top half of one A4 page, with a
 * thin outline to cut along. A birth certificate is a sheet of paper, not a card: its one
 * page fills the A4. Shared by the order-card tool, the customer card page and the
 * shop's counter tool.
 */
class CardCopyPdf
{
    /** ID-1 card size (NID, driving licence, student ID), ISO/IEC 7810. */
    public const CARD_MM = [85.6, 54.0];

    /** A passport's data page (ID-3), ISO/IEC 7810. */
    public const PASSPORT_MM = [125.0, 88.0];

    /** A birth certificate: one upright A4 page, no back. */
    public const PAGE_MM = [210.0, 297.0];

    public const KINDS = ['nid', 'birth', 'student', 'license', 'passport'];

    /** @return array{0: float, 1: float} width and height in mm */
    public static function size(string $kind): array
    {
        return match ($kind) {
            'birth' => self::PAGE_MM,
            'passport' => self::PASSPORT_MM,
            default => self::CARD_MM,
        };
    }

    /** A document that is a single full page: it has no back. */
    public static function isPage(string $kind): bool
    {
        return $kind === 'birth';
    }

    /** A straightened side: a real JPEG, the kind's proportions, sensible size. */
    public function check(UploadedFile $file, string $field, string $kind = 'nid'): void
    {
        $info = @getimagesize($file->getRealPath());
        [$w, $h] = self::size($kind);

        if (! $info || $info[2] !== IMAGETYPE_JPEG || $info[0] < 400 || $info[0] > 3000
            || abs($info[0] / max(1, $info[1]) - $w / $h) > 0.08) {
            throw ValidationException::withMessages([$field => __('orders.errors.nid_invalid')]);
        }
    }

    /**
     * @param  list<string>  $jpegPaths  absolute paths, front first
     * @return string the PDF bytes
     */
    public function pdf(array $jpegPaths, string $kind = 'nid'): string
    {
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetCreator('DokanPrint');
        $pdf->AddPage();

        if (self::isPage($kind)) {
            $pdf->Image($jpegPaths[0], 0, 0, 210, 297, 'JPG');

            return $pdf->Output('S');
        }

        $pdf->SetDrawColor(200, 200, 200);
        $pdf->SetLineWidth(0.1);
        [$w, $h] = self::size($kind);
        $x = (210 - $w) / 2;
        $y = 20.0;

        foreach ($jpegPaths as $path) {
            $pdf->Image($path, $x, $y, $w, $h, 'JPG');
            $pdf->Rect($x, $y, $w, $h);
            $y += $h + 10;
        }

        return $pdf->Output('S');
    }

    /** A small JPEG of a side for the order board. */
    public function thumbnail(string $jpegPath): ?string
    {
        $image = @imagecreatefromjpeg($jpegPath);

        if (! $image) {
            return null;
        }

        $thumb = imagescale($image, 240);
        ob_start();
        imagejpeg($thumb ?: $image, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
