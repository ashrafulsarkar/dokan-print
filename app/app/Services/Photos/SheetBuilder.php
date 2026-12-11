<?php

namespace App\Services\Photos;

use App\Enums\Paper;
use FPDF;

/**
 * Builds the print-sheet PDF with FPDF (§6.4): final JPEGs placed at exact millimetre
 * sizes with light cut marks. Pure PHP, no extensions; the agent prints it with noscale.
 */
class SheetBuilder
{
    public function __construct(private SheetLayout $layout) {}

    /**
     * @param  list<array{path: string, copies: int}>  $photos  absolute JPEG paths and how many of each
     * @return array{pdf: string, layout: array<string, mixed>}
     */
    public function build(array $photos, float $photoW, float $photoH, Paper $paper): array
    {
        $total = array_sum(array_column($photos, 'copies'));
        $layout = $this->layout->compute($photoW, $photoH, $paper, $total);

        $pdf = new FPDF($layout['orientation'], 'mm', [$paper->sizeMm()[0], $paper->sizeMm()[1]]);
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
                $x = $layout['offset_x'] + $col * ($photoW + $layout['gap']);
                $y = $layout['offset_y'] + $row * ($photoH + $layout['gap']);

                $pdf->Image($path, $x, $y, $photoW, $photoH, 'JPG');
                $this->cutMarks($pdf, $x, $y, $photoW, $photoH);
            }
        }

        return ['pdf' => $pdf->Output('S'), 'layout' => $layout];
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
