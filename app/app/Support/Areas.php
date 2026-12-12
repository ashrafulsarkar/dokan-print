<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Districts and upazilas for the directory (§5.6). Districts are stored by slug. */
final class Areas
{
    /** @return array<string, array{bn: string, en: string, division: string}> */
    public static function districts(): array
    {
        return config('bd.districts');
    }

    public static function districtName(?string $slug, ?string $locale = null): ?string
    {
        $d = $slug ? (self::districts()[$slug] ?? null) : null;

        return $d ? $d[$locale ?? app()->getLocale()] ?? $d['en'] : $slug;
    }

    /** Accept a slug, an English or a Bangla name; null when it is not a district. */
    public static function normalizeDistrict(?string $input): ?string
    {
        $input = trim((string) $input);

        if ($input === '') {
            return null;
        }

        $slug = Str::slug($input);

        foreach (self::districts() as $key => $d) {
            if ($key === $slug || $d['bn'] === $input || Str::slug($d['en']) === $slug) {
                return $key;
            }
        }

        return null;
    }

    /** URL part for an upazila name as the shop typed it ("Kasba" → kasba, "সদর" → sdr). */
    public static function upazilaSlug(?string $name): ?string
    {
        $slug = Str::slug(trim((string) $name));

        return $slug !== '' ? Str::limit($slug, 60, '') : null;
    }

    /** Distance in kilometres between two points (Haversine). */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
