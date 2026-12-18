<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\PrintJobStatus;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Credit\CreditLedger;
use App\Services\Photos\SavedPhotoService;
use App\Services\SignalService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The board's status changes (§8.1): problem, ready, delivered, cancel. One place for
 * them, because they come two ways: from the dashboard while online, and from the print
 * agent's queue of changes made without internet (decision 100).
 */
class OrderStatusActions
{
    public const OFFLINE = ['problem', 'ready', 'delivered', 'cancel'];

    public function __construct(
        private SignalService $signals,
        private CreditLedger $ledger,
        private SavedPhotoService $savedPhotos,
    ) {}

    /** "সমস্যা জানান": the message shows on the customer's status page. */
    public function problem(Order $order, string $message): void
    {
        $order->forceFill(['status' => OrderStatus::NeedsCustomer, 'problem_message' => $message])->save();
        $this->signals->bumpOrder($order);
    }

    /**
     * "রেডি" by hand: the shop printed without the agent. Prints still waiting in the
     * queue are dropped so they do not come out later.
     */
    public function ready(Order $order): void
    {
        $order->items->each(fn (OrderItem $i) => $i->printJobs()->where('status', PrintJobStatus::Queued)->delete());
        $order->forceFill(['status' => OrderStatus::Ready, 'problem_message' => null])->save();
        $this->savedPhotos->capture($order);
        $this->signals->bumpOrder($order);
    }

    public function delivered(Order $order, ?CarbonInterface $at = null): void
    {
        $order->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => $at ?? now()])->save();
        // Digital-only photos (Teletalk) are never "printed"; keep them once handed over.
        $this->savedPhotos->capture($order);
        $this->signals->bumpOrder($order);
    }

    public function cancel(Order $order, string $reason): void
    {
        $order->forceFill(['status' => OrderStatus::Cancelled, 'cancel_reason' => $reason])->save();
        $this->ledger->removeOrderCharge($order);
        $order->items->each(fn (OrderItem $i) => $i->printJobs()->where('status', PrintJobStatus::Queued)->delete());
        $this->signals->bumpOrder($order);
    }

    /**
     * Apply one change the print agent queued offline, once: a resend is answered from the
     * record. Returns [outcome, reason]: applied, or skipped and why.
     *
     * @param  array{client_ref: string, order_id: int, action: string, message?: ?string, reason?: ?string}  $data
     * @return array{0: string, 1: ?string}
     */
    public function applyOffline(Device $device, array $data, CarbonInterface $madeAt): array
    {
        return DB::transaction(function () use ($device, $data, $madeAt) {
            $done = DB::table('offline_order_actions')
                ->where('shop_id', $device->shop_id)->where('client_ref', $data['client_ref'])->first();
            if ($done) {
                return [$done->outcome, $done->reason];
            }

            $order = Order::query()->with('items')->lockForUpdate()->find($data['order_id']);
            $reason = $order ? $this->staleReason($order, $data['action']) : 'missing';

            if ($order && $reason === null) {
                match ($data['action']) {
                    'problem' => $this->problem($order, (string) $data['message']),
                    'ready' => $this->ready($order),
                    'delivered' => $this->delivered($order, $madeAt),
                    'cancel' => $this->cancel($order, (string) $data['reason']),
                };
            }

            $outcome = $reason === null ? 'applied' : 'skipped';
            DB::table('offline_order_actions')->insert([
                'shop_id' => $device->shop_id,
                'device_id' => $device->id,
                'order_id' => $order?->id,
                'client_ref' => $data['client_ref'],
                'action' => $data['action'],
                'outcome' => $outcome,
                'reason' => $reason,
                'made_at' => $madeAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [$outcome, $reason];
        });
    }

    /**
     * Why a change made offline no longer fits the order as the server has it now, or
     * null when it still does. The shop saw an older copy: someone else may have handed
     * the order over or cancelled it meanwhile, and that must not be undone.
     */
    public function staleReason(Order $order, string $action): ?string
    {
        $closed = ! in_array($order->status, OrderStatus::open(), true);

        return match ($action) {
            'problem' => $closed ? 'closed' : null,
            'ready' => $closed ? 'closed' : null,
            'delivered' => $order->status === OrderStatus::Cancelled ? 'cancelled' : null,
            'cancel' => $order->status === OrderStatus::Delivered ? 'delivered' : null,
            default => 'unknown',
        };
    }
}
