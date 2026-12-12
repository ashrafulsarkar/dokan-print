<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\PaymentGatewayType;
use App\Enums\SubscriptionPaymentStatus;
use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Subscription payment (§10.4). `amount` is what the shop pays after the coupon;
 * `subtotal` the plan price, `discount` the coupon part.
 *
 * @property int $id
 * @property int $shop_id
 * @property int|null $subscription_id
 * @property int|null $plan_id
 * @property BillingCycle|null $billing_cycle
 * @property PaymentGatewayType $gateway
 * @property int $amount
 * @property int $subtotal
 * @property int $discount
 * @property SubscriptionPaymentStatus $status
 * @property string|null $transaction_id
 * @property string|null $sender_number
 * @property array<string, mixed>|null $gateway_payload
 * @property int|null $coupon_id
 * @property Carbon|null $paid_at
 * @property Carbon|null $refunded_at
 * @property-read Plan|null $plan
 * @property-read Shop $shop
 */
#[Fillable([
    'shop_id', 'subscription_id', 'plan_id', 'billing_cycle', 'subtotal', 'discount', 'gateway', 'amount',
    'currency', 'status', 'transaction_id', 'sender_number', 'gateway_payload', 'coupon_id', 'approved_by',
    'paid_at', 'rejected_reason', 'refunded_at',
])]
class Payment extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return [
            'gateway' => PaymentGatewayType::class,
            'status' => SubscriptionPaymentStatus::class,
            'billing_cycle' => BillingCycle::class,
            'amount' => 'integer',
            'subtotal' => 'integer',
            'discount' => 'integer',
            'gateway_payload' => 'array',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function isManual(): bool
    {
        return $this->gateway->isManual();
    }
}
