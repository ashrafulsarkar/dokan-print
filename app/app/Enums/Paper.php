<?php

namespace App\Enums;

enum Paper: string
{
    case A4 = 'A4';
    case Legal = 'Legal';
    case Letter = 'Letter';
    case R4 = '4R';

    /**
     * Paper size in millimetres, portrait: [width, height].
     *
     * @return array{0: float, 1: float}
     */
    public function sizeMm(): array
    {
        return match ($this) {
            self::A4 => [210.0, 297.0],
            self::Legal => [215.9, 355.6],
            self::Letter => [215.9, 279.4],
            self::R4 => [101.6, 152.4],
        };
    }

    /** Paper sizes a document can be printed on. */
    public static function documentPapers(): array
    {
        return [self::A4, self::Legal, self::Letter];
    }

    /** Paper sizes a photo sheet can be laid out on. */
    public static function photoPapers(): array
    {
        return [self::R4, self::A4];
    }
}
