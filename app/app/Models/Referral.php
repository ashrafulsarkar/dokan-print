<?php

namespace App\Models;

use App\Enums\ReferralStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Shop-to-shop referral (§10.5). Not scoped to one shop: it joins two.
 *
 * @property int $id
 * @property int $referrer_shop_id
 * @property int $referred_shop_id
 * @property string $code_used
 * @property ReferralStatus $status
 * @property Carbon|null $qualified_at
 * @property int|null $reward_days_referrer
 * @property int|null $reward_days_referred
 * @property string|null $rejected_reason
 * @property-read Shop $referrer
 * @property-read Shop $referred
 */
#[Fillable([
    'referrer_shop_id', 'referred_shop_id', 'code_used', 'status', 'qualified_at', 'reward_days_referrer',
    'reward_days_referred', 'rejected_reason',
])]
class Referral extends Model
{
    protected function casts(): array
    {
        return [
            'status' => ReferralStatus::class,
            'qualified_at' => 'datetime',
        ];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'referrer_shop_id');
    }

    public function referred(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'referred_shop_id');
    }
}
