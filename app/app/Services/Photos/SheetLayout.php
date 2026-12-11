<?php

namespace App\Services\Photos;

use App\Enums\Paper;

/**
 * Works out how many photos fit on a sheet (§6.4): tries portrait and landscape and keeps
 * whichever fits more. A 35×45 mm passport photo fits 8 on a 4R sheet.
 */
class SheetLayout
{
    /**
     * @return array{paper: string, orientation: string, page_w: float, page_h: float, cols: int, rows: int,
     *     per_sheet: int, sheets: int, copies: int, cell_w: float, cell_h: float, gap: float,
     *     offset_x: float, offset_y: float}
     */
    public function compute(float $photoW, float $photoH, Paper $paper, int $copies, ?float $margin = null, ?float $gap = null): array
    {
        $margin ??= (float) config('dokanprint.sheet_margin_mm');
        $gap ??= (float) config('dokanprint.sheet_gap_mm');
        [$pw, $ph] = $paper->sizeMm();

        $best = null;

        foreach (['P' => [$pw, $ph], 'L' => [$ph, $pw]] as $orientation => [$w, $h]) {
            $cols = (int) floor(($w - 2 * $margin + $gap) / ($photoW + $gap));
            $rows = (int) floor(($h - 2 * $margin + $gap) / ($photoH + $gap));
            $count = max(0, $cols) * max(0, $rows);

            if ($best === null || $count > $best['per_sheet']) {
                $best = ['orientation' => $orientation, 'page_w' => $w, 'page_h' => $h, 'cols' => $cols, 'rows' => $rows, 'per_sheet' => $count];
            }
        }

        if ($best['per_sheet'] < 1) {
            throw new \InvalidArgumentException('Photo does not fit on this paper.');
        }

        $copies = max(1, $copies);
        $gridW = $best['cols'] * $photoW + ($best['cols'] - 1) * $gap;
        $gridH = $best['rows'] * $photoH + ($best['rows'] - 1) * $gap;

        return $best + [
            'paper' => $paper->value,
            'sheets' => (int) ceil($copies / $best['per_sheet']),
            'copies' => $copies,
            'cell_w' => $photoW,
            'cell_h' => $photoH,
            'gap' => $gap,
            // Centre the grid on the page.
            'offset_x' => round(($best['page_w'] - $gridW) / 2, 2),
            'offset_y' => round(($best['page_h'] - $gridH) / 2, 2),
        ];
    }
}
