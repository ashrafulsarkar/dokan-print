<?php

namespace App\Models;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\NotifyCustomer;
use App\Models\Concerns\BelongsToShop;
use App\Services\Billing\OrderUsage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $shop_id
 * @property string $public_id
 * @property int $token_no
 * @property Carbon $token_date
 * @property OrderStatus $status
 * @property PaymentStatus $payment_status
 * @property OrderSource $source
 * @property int $subtotal
 * @property int $total
 * @property int $paid_amount Money received so far (paisa); can be less than the total
 * @property bool $was_fulfilled Ready or delivered at least once
 * @property bool $total_overridden
 * @property bool $keep_photos
 * @property string|null $customer_phone
 */
#[Fillable([
    'shop_id', 'public_id', 'token_no', 'token_date', 'customer_name', 'customer_phone', 'customer_note',
    'status', 'problem_message', 'cancel_reason', 'subtotal', 'total', 'paid_amount', 'total_overridden', 'payment_method',
    'payment_status', 'paid_at', 'reviewed_by', 'delivered_at', 'source', 'credit_customer_id', 'keep_photos',
    'files_deleted_at', 'notify_channel', 'notify_to', 'counter_id',
])]
class Order extends Model
{
    use BelongsToShop, HasFactory, HasUlids;

    /** Only public_id is a ULID; the primary key stays an integer. */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * Every new order, whoever makes it (customer page, counter, reprint), passes the
     * plan check here (§10.3): expired subscription, suspension or a full monthly
     * allowance stops it; 80% / 100% alerts go out after it is saved.
     */
    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $shop = Shop::query()->find($order->shop_id);

            if ($shop) {
                app(OrderUsage::class)->ensureCanCreate($shop);
            }
        });

        static::created(function (Order $order) {
            $shop = Shop::query()->find($order->shop_id);

            if ($shop) {
                app(OrderUsage::class)->recordCreated($shop);
            }
        });

        // The work was done: cancelling later does not give the monthly allowance back.
        static::saving(function (Order $order) {
            if (in_array($order->status, [OrderStatus::Ready, OrderStatus::Delivered], true)) {
                $order->was_fulfilled = true;
            }
        });

        // Ready / problem / cancelled → tell the customer on the channel they used (§16).
        static::updated(function (Order $order) {
            if ($order->notify_channel && $order->wasChanged('status') && in_array($order->status, NotifyCustomer::STATUSES, true)) {
                NotifyCustomer::dispatch($order->id, $order->status->value)->afterCommit();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'source' => OrderSource::class,
            'token_date' => 'date',
            'paid_at' => 'datetime',
            'delivered_at' => 'datetime',
            'files_deleted_at' => 'datetime',
            'total_overridden' => 'boolean',
            'was_fulfilled' => 'boolean',
            'keep_photos' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function creditCustomer(): BelongsTo
    {
        return $this->belongsTo(CreditCustomer::class);
    }

    /** What the customer still has to pay, in paisa. */
    public function amountDue(): int
    {
        return $this->payment_status === PaymentStatus::Paid ? 0 : max(0, $this->total - (int) $this->paid_amount);
    }

    /** Money received for this order, never more than its total. */
    public function amountReceived(): int
    {
        return $this->total - $this->amountDue();
    }

    public function statusUrl(): string
    {
        return route('customer.order', $this->public_id);
    }

    /** A customer's bKash TrxID waiting for the shop to check. */
    public function pendingPayment(): HasOne
    {
        return $this->hasOne(OrderPayment::class)->withoutGlobalScopes()
            ->where('method', 'bkash_manual')->where('status', 'pending')->latestOfMany();
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class)->withoutGlobalScopes();
    }
}
