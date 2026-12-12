<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Channels\CustomerNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Tell the customer that the order is ready, needs them, or was cancelled (§16). */
#[Tries(3)]
#[Timeout(30)]
#[Backoff([30, 120])]
class NotifyCustomer implements ShouldQueue
{
    use Queueable;

    public const STATUSES = [OrderStatus::Ready, OrderStatus::NeedsCustomer, OrderStatus::Cancelled];

    public function __construct(public int $orderId, public string $status) {}

    public function handle(CustomerNotifier $notifier): void
    {
        $order = Order::withoutGlobalScopes()->with('shop')->find($this->orderId);

        // Only if the order is still in the state we were asked about.
        if ($order && $order->status->value === $this->status) {
            $notifier->notify($order);
        }
    }
}
