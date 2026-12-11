<?php

namespace App\Enums;

enum PrintJobType: string
{
    case Print = 'print';
    case Convert = 'convert';
}
