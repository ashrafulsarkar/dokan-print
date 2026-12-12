<?php

namespace App\Support;

use App\Models\Shop;

/**
 * What the customer sees of the shop's own brand (Phase 5). Without the `branding`
 * feature: DokanPrint's teal, the shop's first letter, and "চলে DokanPrint দিয়ে".
 */
final class Branding
{
    public const DEFAULT_COLOR = '#0f766e';

    /** @return array{logo_url: ?string, color: string, light: string, powered_by: bool} */
    public static function for(Shop $shop): array
    {
        $allowed = $shop->plan()->allows('branding');
        $color = $allowed && $shop->brand_color ? $shop->brand_color : self::DEFAULT_COLOR;

        return [
            'logo_url' => $allowed && $shop->logo_path ? route('shop.logo', $shop) : null,
            'color' => $color,
            'light' => self::mix($color, 0.9),
            'powered_by' => ! $allowed,
        ];
    }

    /** Blend a colour with white: 0 = the colour, 1 = white. */
    public static function mix(string $hex, float $white): string
    {
        [$r, $g, $b] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
        $c = fn (int $v) => (int) round($v + (255 - $v) * $white);

        return sprintf('#%02x%02x%02x', $c($r), $c($g), $c($b));
    }

    /** Dark enough for white text on it (WCAG relative luminance). */
    public static function readable(string $hex): bool
    {
        [$r, $g, $b] = array_map(function ($v) {
            $v /= 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, sscanf(ltrim($hex, '#'), '%02x%02x%02x'));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b <= 0.18;
    }
}
