<?php

namespace App\Enums;

enum PriceRounding: string
{
    case Nearest10 = 'nearest_10';
    case Nearest1 = 'nearest_1';
    case None = 'none';
}
