<?php

namespace App\Enums;

enum LedgerType: string
{
    case Charge = 'charge';
    case Payment = 'payment';
    case Adjustment = 'adjustment';
}
