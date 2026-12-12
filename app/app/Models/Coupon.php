<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\CouponType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Subscription coupon (§11.3). `value` is a percent (1–100) or paisa.
 *
 * @property int $id
 * @property string $code
 * @property CouponType $type
 * @property int $value
 * @property list<int>|null $plan_ids
 * @property list<string>|null $billing_cycles
 * @property int|null $max_uses
 * @property int $used_count
 * @property bool $first_payment_only
 * @property bool $is_active
 * @property Carbon|null $expires_at
 */
#[Fillable([
    'code', 'type', 'value', 'plan_ids', 'billing_cycles', 'max_uses', 'used_count', 'first_payment_only',
    'expires_at', 'is_active',
])]
class Coupon extends Model
{
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'integer',
            'plan_ids' => 'array',
            'billing_cycles' => 'array',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'first_payment_only' => 'boolean',
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }

    public function appliesTo(Plan $plan, BillingCycle $cycle): bool
    {
        return ($this->plan_ids === null || $this->plan_ids === [] || in_array($plan->id, array_map('intval', $this->plan_ids), true))
            && ($this->billing_cycles === null || $this->billing_cycles === [] || in_array($cycle->value, $this->billing_cycles, true));
    }

    /** Paisa off a price; never more than the price. */
    public function discountOn(int $price): int
    {
        $off = $this->type === CouponType::Percent
            ? (int) round($price * min(100, $this->value) / 100)
            : $this->value;

        return max(0, min($price, $off));
    }
}
