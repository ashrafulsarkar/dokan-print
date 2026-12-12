<?php

namespace App\Models;

use App\Enums\OrderPaymentStatus;
use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $method
 * @property int $amount
 * @property OrderPaymentStatus $status
 * @property string|null $trx_id
 * @property string|null $gateway_ref
 */
#[Fillable(['shop_id', 'order_id', 'method', 'amount', 'status', 'trx_id', 'sender_number', 'gateway_ref', 'raw', 'decided_by', 'decided_at'])]
class OrderPayment extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return [
            'status' => OrderPaymentStatus::class,
            'raw' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScopes();
    }
}
