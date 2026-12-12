<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $shop_id
 * @property int $payment_id
 * @property string $number
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property int $subtotal
 * @property int $discount
 * @property int $total
 * @property string|null $pdf_path
 * @property-read Payment $payment
 */
#[Fillable(['shop_id', 'payment_id', 'number', 'period_start', 'period_end', 'subtotal', 'discount', 'total', 'pdf_path'])]
class Invoice extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'subtotal' => 'integer',
            'discount' => 'integer',
            'total' => 'integer',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
