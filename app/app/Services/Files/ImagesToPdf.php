<?php

namespace App\Services\Files;

use App\Support\ImageSize;
use FPDF;

/**
 * Fallback when the browser could not make a PDF of paper photos (§14-2): each JPEG/PNG
 * becomes one A4 page, fitted inside 8 mm margins, orientation chosen from the image.
 */
class ImagesToPdf
{
    /** @param  list<string>  $absolutePaths */
    public function convert(array $absolutePaths): string
    {
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetCreator('DokanPrint');
        $margin = 8.0;

        foreach ($absolutePaths as $path) {
            $info = @getimagesize($path);

            if (! $info) {
                throw new \RuntimeException('Not an image.');
            }

            [$iw, $ih] = $info;
            $type = $info[2] === IMAGETYPE_PNG ? 'PNG' : 'JPG';

            // FPDF unpacks PNGs in memory; JPEGs go into the PDF as they are.
            if ($type === 'PNG' && ! ImageSize::isDecodable($path)) {
                throw new \RuntimeException('The image has too many pixels.');
            }

            $landscape = $iw > $ih;
            $pdf->AddPage($landscape ? 'L' : 'P');
            [$pw, $ph] = $landscape ? [297.0, 210.0] : [210.0, 297.0];

            $scale = min(($pw - 2 * $margin) / $iw, ($ph - 2 * $margin) / $ih);
            $w = $iw * $scale;
            $h = $ih * $scale;
            $pdf->Image($path, ($pw - $w) / 2, ($ph - $h) / 2, $w, $h, $type);
        }

        return $pdf->Output('S');
    }
}
