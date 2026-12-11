<?php

namespace App\Support;

/**
 * Parses page ranges such as "1-3,5" (§9.4). The server never cuts the PDF; the agent
 * passes the range to SumatraPDF / CUPS.
 */
final class PageRange
{
    /** Normalise a user-entered range, or null when it is empty/invalid. */
    public static function normalize(?string $range, ?int $pageCount = null): ?string
    {
        $pages = self::pages($range, $pageCount);

        if ($pages === null) {
            return null;
        }

        // Re-compress into "a-b,c" form.
        $parts = [];
        $start = $prev = null;

        foreach ($pages as $p) {
            if ($start === null) {
                $start = $prev = $p;
            } elseif ($p === $prev + 1) {
                $prev = $p;
            } else {
                $parts[] = $start === $prev ? (string) $start : "{$start}-{$prev}";
                $start = $prev = $p;
            }
        }

        $parts[] = $start === $prev ? (string) $start : "{$start}-{$prev}";

        return implode(',', $parts);
    }

    /**
     * @return list<int>|null sorted unique page numbers, or null when empty/invalid
     */
    public static function pages(?string $range, ?int $pageCount = null): ?array
    {
        $range = trim((string) $range);

        if ($range === '' || ! preg_match('/^\s*\d+(\s*-\s*\d+)?(\s*,\s*\d+(\s*-\s*\d+)?)*\s*$/', $range)) {
            return null;
        }

        $pages = [];

        foreach (explode(',', $range) as $part) {
            $bounds = array_map('intval', array_map('trim', explode('-', $part)));
            [$from, $to] = [$bounds[0], $bounds[1] ?? $bounds[0]];

            if ($from < 1 || $to < $from) {
                return null;
            }

            if ($pageCount !== null) {
                if ($from > $pageCount) {
                    continue;
                }
                $to = min($to, $pageCount);
            }

            if ($to - $from > 5000) {
                return null;
            }

            for ($p = $from; $p <= $to; $p++) {
                $pages[$p] = $p;
            }
        }

        if ($pages === []) {
            return null;
        }

        ksort($pages);

        return array_values($pages);
    }

    public static function count(?string $range, ?int $pageCount): ?int
    {
        if ($range === null || trim($range) === '') {
            return $pageCount;
        }

        $pages = self::pages($range, $pageCount);

        return $pages === null ? $pageCount : count($pages);
    }
}
