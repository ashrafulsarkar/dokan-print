<?php

namespace App\Services\Billing;

use App\Enums\BillingCycle;
use App\Models\Coupon;
use App\Models\Plan;

/** What a checkout costs: plan price, coupon discount and the total (all paisa). */
final readonly class Quote
{
    public function __construct(
        public Plan $plan,
        public BillingCycle $cycle,
        public int $subtotal,
        public int $discount,
        public ?Coupon $coupon,
    ) {}

    public function total(): int
    {
        return max(0, $this->subtotal - $this->discount);
    }
}
