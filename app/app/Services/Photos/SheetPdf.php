<?php

namespace App\Services\Photos;

use FPDF;

/** FPDF that can also place a JPEG turned a quarter turn, for photos lying on their side. */
class SheetPdf extends FPDF
{
    /** A $w × $h photo turned 90°, centred on ($cx, $cy): it takes $h × $w on the page. */
    public function rotatedImage(string $path, float $cx, float $cy, float $w, float $h): void
    {
        $x = $cx * $this->k;
        $y = ($this->h - $cy) * $this->k;
        $this->_out(sprintf('q 0 1 -1 0 %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $x, $y, -$x, -$y));
        $this->Image($path, $cx - $w / 2, $cy - $h / 2, $w, $h, 'JPG');
        $this->_out('Q');
    }
}
