<?php

namespace App\Enums;

enum PaymentGatewayType: string
{
    case ManualBkash = 'manual_bkash';
    case ManualNagad = 'manual_nagad';
    case Sslcommerz = 'sslcommerz';
    case Bkash = 'bkash';
    /** Given by the super admin (plan changed or period extended by hand). */
    case Admin = 'admin';
    /** Nothing to pay: a 100% coupon. */
    case Coupon = 'coupon';

    public function isManual(): bool
    {
        return in_array($this, [self::ManualBkash, self::ManualNagad], true);
    }
}
