<?php

namespace App\Services\Photos;

use App\Enums\Paper;
use FPDF;

/**
 * Builds the print-sheet PDF with FPDF (§6.4): final JPEGs placed at exact millimetre
 * sizes with light cut marks, shared between neighbours when the photos have a white edge. Pure PHP, no extensions; the agent prints it with noscale.
 */
class SheetBuilder
{
    public function __construct(private SheetLayout $layout) {}

    /**
     * @param  list<array{path: string, copies: int}>  $photos  absolute JPEG paths and how many of each
     * @param  float  $border  white edge in mm, inside $photoW × $photoH
     * @return array{pdf: string, layout: array<string, mixed>}
     */
    public function build(array $photos, float $photoW, float $photoH, Paper $paper, float $border = 0): array
    {
        $total = array_sum(array_column($photos, 'copies'));
        // With a white edge the photos stand side by side: one cut parts two of them.
        $layout = $this->layout->compute($photoW, $photoH, $paper, $total, gap: $border > 0 ? 0.0 : null);

        // Always an upright page, so the printer never turns it (see SheetLayout).
        $pdf = new SheetPdf('P', 'mm', [$paper->sizeMm()[0], $paper->sizeMm()[1]]);
        [$cellW, $cellH, $rotated] = [$layout['cell_w'], $layout['cell_h'], $layout['rotated']];
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetCreator('DokanPrint');
        $pdf->SetDrawColor(190, 190, 190);
        $pdf->SetLineWidth(0.1);

        $queue = [];
        foreach ($photos as $photo) {
            for ($i = 0; $i < max(1, $photo['copies']); $i++) {
                $queue[] = $photo['path'];
            }
        }

        foreach (array_chunk($queue, $layout['per_sheet']) as $sheet) {
            $pdf->AddPage();

            foreach ($sheet as $index => $path) {
                $col = $index % $layout['cols'];
                $row = intdiv($index, $layout['cols']);
                $x = $layout['offset_x'] + $col * ($cellW + $layout['gap']);
                $y = $layout['offset_y'] + $row * ($cellH + $layout['gap']);

                $this->photo($pdf, $path, $x, $y, $photoW, $photoH, $border, $rotated);

                if ($border <= 0) {
                    $this->cutMarks($pdf, $x, $y, $cellW, $cellH);
                }
            }

            // Drawn last, so no photo's white edge covers its neighbour's marks.
            if ($border > 0) {
                foreach (array_keys($sheet) as $index) {
                    $this->cornerCrosses(
                        $pdf,
                        $layout['offset_x'] + ($index % $layout['cols']) * $cellW,
                        $layout['offset_y'] + intdiv($index, $layout['cols']) * $cellH,
                        $cellW,
                        $cellH,
                        $border * 2 / 3,
                    );
                }
            }
        }

        return ['pdf' => $pdf->Output('S'), 'layout' => $layout];
    }

    /**
     * The picture inside its white edge. The space left has a slightly other shape than the
     * photo, so the photo covers it (never stretched) and the edge hides the sliver over it.
     */
    private function photo(SheetPdf $pdf, string $path, float $x, float $y, float $w, float $h, float $border, bool $rotated = false): void
    {
        $scale = $border > 0 ? max(($w - 2 * $border) / $w, ($h - 2 * $border) / $h) : 1.0;
        [$iw, $ih] = [$w * $scale, $h * $scale];

        // Lying on its side, the photo takes h × w on the page.
        if ($rotated) {
            $pdf->rotatedImage($path, $x + $h / 2, $y + $w / 2, $iw, $ih);
            [$w, $h] = [$h, $w];
        } else {
            $pdf->Image($path, $x + ($w - $iw) / 2, $y + ($h - $ih) / 2, $iw, $ih, 'JPG');
        }

        if ($border <= 0) {
            return;
        }

        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect($x, $y, $w, $border, 'F');
        $pdf->Rect($x, $y + $h - $border, $w, $border, 'F');
        $pdf->Rect($x, $y, $border, $h, 'F');
        $pdf->Rect($x + $w - $border, $y, $border, $h, 'F');
    }

    /** A small cross on each corner of the cut size, short enough to stay in the white edge. */
    private function cornerCrosses(FPDF $pdf, float $x, float $y, float $w, float $h, float $arm): void
    {
        foreach ([[$x, $y], [$x + $w, $y], [$x, $y + $h], [$x + $w, $y + $h]] as [$cx, $cy]) {
            $pdf->Line($cx - $arm, $cy, $cx + $arm, $cy);
            $pdf->Line($cx, $cy - $arm, $cx, $cy + $arm);
        }
    }

    /** Short corner ticks just outside each photo, so they guide the cut without showing. */
    private function cutMarks(FPDF $pdf, float $x, float $y, float $w, float $h): void
    {
        $len = 1.2;
        $off = 0.3;

        foreach ([[$x, $y, -1, -1], [$x + $w, $y, 1, -1], [$x, $y + $h, -1, 1], [$x + $w, $y + $h, 1, 1]] as [$cx, $cy, $dx, $dy]) {
            $pdf->Line($cx + $dx * $off, $cy, $cx + $dx * ($off + $len), $cy);
            $pdf->Line($cx, $cy + $dy * $off, $cx, $cy + $dy * ($off + $len));
        }
    }
}
