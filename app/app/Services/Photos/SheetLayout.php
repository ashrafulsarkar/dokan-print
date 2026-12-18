<?php

namespace App\Services\Photos;

use App\Enums\Paper;

/**
 * Works out how many photos fit on a sheet (§6.4). The page is always upright, as the paper
 * sits in the printer: a landscape page gets turned on the way out and its photos land at
 * the bottom edge. Photos stand upright, or lie on their side when that needs fewer sheets
 * (a 35×45 mm passport photo fits 8 to a 4R sheet lying down, 6 standing). The grid starts
 * at the top of the page, centred across it.
 */
class SheetLayout
{
    private const TOP_MM = 5.0;

    /**
     * @return array{paper: string, orientation: string, rotated: bool, page_w: float, page_h: float, cols: int, rows: int,
     *     per_sheet: int, sheets: int, copies: int, cell_w: float, cell_h: float, gap: float,
     *     offset_x: float, offset_y: float}
     *
     * cell_w × cell_h is the space one photo takes on the page: photoH × photoW when rotated.
     */
    public function compute(float $photoW, float $photoH, Paper $paper, int $copies, ?float $margin = null, ?float $gap = null): array
    {
        $margin ??= (float) config('dokanprint.sheet_margin_mm');
        $gap ??= (float) config('dokanprint.sheet_gap_mm');
        [$pw, $ph] = $paper->sizeMm();
        $copies = max(1, $copies);
        $best = null;

        // Upright first; lying down only wins when it saves a sheet.
        foreach ([false => [$photoW, $photoH], true => [$photoH, $photoW]] as $rotated => [$cw, $ch]) {
            $cols = (int) floor(($pw - 2 * $margin + $gap) / ($cw + $gap));
            $rows = (int) floor(($ph - 2 * $margin + $gap) / ($ch + $gap));
            $count = max(0, $cols) * max(0, $rows);
            $sheets = $count > 0 ? (int) ceil($copies / $count) : PHP_INT_MAX;

            if ($best === null || $sheets < $best['sheets']) {
                $best = ['rotated' => (bool) $rotated, 'cols' => $cols, 'rows' => $rows, 'per_sheet' => $count, 'sheets' => $sheets, 'cell_w' => $cw, 'cell_h' => $ch];
            }
        }

        if ($best['per_sheet'] < 1) {
            throw new \InvalidArgumentException('Photo does not fit on this paper.');
        }

        $gridW = $best['cols'] * $best['cell_w'] + ($best['cols'] - 1) * $gap;
        $gridH = $best['rows'] * $best['cell_h'] + ($best['rows'] - 1) * $gap;
        // Most printers cannot reach the first few mm of the paper: start 5 mm down when there is room.
        $top = min(($ph - $gridH) / 2, max($margin, self::TOP_MM));

        return $best + [
            'paper' => $paper->value,
            'orientation' => 'P',
            'page_w' => $pw,
            'page_h' => $ph,
            'copies' => $copies,
            'gap' => $gap,
            'offset_x' => round(($pw - $gridW) / 2, 2),
            'offset_y' => round($top, 2),
        ];
    }
}
