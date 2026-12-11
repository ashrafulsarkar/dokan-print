<?php

namespace App\Support;

/**
 * Bangladeshi mobile numbers in one form, "01XXXXXXXXX", so the same customer is found
 * whether they typed "+880 17…", "017-…" or Bangla digits (saved photos, credit ledger).
 */
final class Phone
{
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $phone = strtr($phone, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)));
        $digits = preg_replace('/\D+/', '', $phone);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '88') && strlen($digits) === 13) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }
}
