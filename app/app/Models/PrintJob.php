<?php

namespace App\Models;

use App\Enums\PrintJobStatus;
use App\Enums\PrintJobType;
use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $shop_id
 * @property int $order_item_id
 * @property int|null $device_id
 * @property PrintJobType $type
 * @property PrintJobStatus $status
 * @property int $attempts
 */
#[Fillable(['shop_id', 'order_item_id', 'device_id', 'type', 'status', 'attempts', 'claimed_at', 'finished_at', 'error'])]
class PrintJob extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return [
            'type' => PrintJobType::class,
            'status' => PrintJobStatus::class,
            'claimed_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
