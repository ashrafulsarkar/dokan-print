<?php

namespace App\Support;

/**
 * A small file can hold a huge picture ("decompression bomb"): decoding it needs about
 * five bytes of memory per pixel. Check this before any GD or FPDF decoding on the server.
 */
class ImageSize
{
    /** Above the 48–50 MP photos of current phones. */
    public const MAX_PIXELS = 51_000_000;

    public static function isDecodable(string $absolutePath): bool
    {
        $info = @getimagesize($absolutePath);

        return $info !== false && $info[0] > 0 && $info[1] > 0 && $info[0] * $info[1] <= self::MAX_PIXELS;
    }
}
