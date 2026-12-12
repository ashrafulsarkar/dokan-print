<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToShop;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $shop_id
 * @property int $plan_id
 * @property BillingCycle $billing_cycle
 * @property int $price_paid
 * @property SubscriptionStatus $status
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_start
 * @property Carbon|null $current_period_end
 * @property Carbon|null $cancelled_at
 * @property array<string, string>|null $reminders
 * @property-read Plan $plan
 */
#[Fillable([
    'shop_id', 'plan_id', 'billing_cycle', 'price_paid', 'status', 'trial_ends_at', 'current_period_start',
    'current_period_end', 'cancelled_at', 'reminders',
])]
class Subscription extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return [
            'billing_cycle' => BillingCycle::class,
            'status' => SubscriptionStatus::class,
            'price_paid' => 'integer',
            'trial_ends_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminders' => 'array',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** When the paid (or trial) time runs out. */
    public function endsAt(): ?CarbonInterface
    {
        return $this->status === SubscriptionStatus::Trialing
            ? ($this->trial_ends_at ?? $this->current_period_end)
            : $this->current_period_end;
    }

    public function isTrial(): bool
    {
        return $this->status === SubscriptionStatus::Trialing;
    }

    /**
     * The status as of now, worked out from the dates (§10.1) so that access is right even
     * when the daily job has not run yet: time left → trialing/active, then `grace_days`
     * of grace, then expired.
     */
    public function effectiveStatus(?CarbonInterface $at = null): SubscriptionStatus
    {
        $at ??= now();
        $end = $this->endsAt();

        if ($this->status === SubscriptionStatus::Expired || ! $end) {
            return SubscriptionStatus::Expired;
        }

        if ($at->lt($end)) {
            return $this->status === SubscriptionStatus::Trialing ? SubscriptionStatus::Trialing : SubscriptionStatus::Active;
        }

        $graceDays = (int) Setting::get('grace_days');

        return $at->lt($end->copy()->addDays($graceDays)) ? SubscriptionStatus::Grace : SubscriptionStatus::Expired;
    }

    public function graceEndsAt(): ?CarbonInterface
    {
        return $this->endsAt()?->copy()->addDays((int) Setting::get('grace_days'));
    }
}
