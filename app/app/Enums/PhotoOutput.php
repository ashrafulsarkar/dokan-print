<?php

namespace App\Enums;

enum PhotoOutput: string
{
    case Print = 'print';
    case Digital = 'digital';
    case Both = 'both';
}
