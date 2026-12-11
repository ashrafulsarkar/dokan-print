<?php

namespace App\Support;

/**
 * Money is always stored as integer paisa (৳2.50 = 250). This formats it for display.
 */
final class Money
{
    private const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    public static function format(int $paisa, ?string $locale = null, bool $decimals = true): string
    {
        $locale ??= app()->getLocale();
        $negative = $paisa < 0;
        $paisa = abs($paisa);

        $taka = intdiv($paisa, 100);
        $fraction = $paisa % 100;

        $text = self::groupSouthAsian((string) $taka);

        if ($decimals) {
            $text .= '.'.str_pad((string) $fraction, 2, '0', STR_PAD_LEFT);
        }

        if ($locale === 'bn') {
            $text = self::bnDigits($text);
        }

        return ($negative ? '-' : '').'৳'.$text;
    }

    /** "৳40" style, dropping ".00" when the amount is whole. */
    public static function short(int $paisa, ?string $locale = null): string
    {
        return self::format($paisa, $locale, decimals: $paisa % 100 !== 0);
    }

    /** Convert a taka amount (e.g. "1.5") from a form into paisa. */
    public static function toPaisa(string|int|float $taka): int
    {
        return (int) round(((float) $taka) * 100);
    }

    public static function bnDigits(string $text): string
    {
        return strtr($text, array_combine(range(0, 9), self::BN_DIGITS));
    }

    /** 1,25,000 style grouping used in Bangladesh. */
    private static function groupSouthAsian(string $digits): string
    {
        if (strlen($digits) <= 3) {
            return $digits;
        }

        $last3 = substr($digits, -3);
        $rest = substr($digits, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);

        return $rest.','.$last3;
    }
}
