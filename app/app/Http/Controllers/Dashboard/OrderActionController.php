<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Printing\PrintPricing;
use App\Services\Printing\PrintService;
use App\Services\SignalService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Whole-order actions (§8.1): print all, problem, paid, delivered, cancel, price, reprint. */
class OrderActionController extends Controller
{
    public function __construct(
        private PrintService $printing,
        private PrintPricing $pricing,
        private SignalService $signals,
    ) {}

    public function printAll(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $this->printing->printAll($order->load('items'), $request->user());

        return back();
    }

    /** "সমস্যা জানান" — the message shows on the customer's status page. */
    public function problem(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $data = $request->validate(['message' => ['required', 'string', 'max:500']]);

        $order->forceFill(['status' => OrderStatus::NeedsCustomer, 'problem_message' => $data['message']])->save();
        $this->signals->bumpOrder($order);

        return back();
    }

    public function paid(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $paid = $request->boolean('paid', true);

        $order->forceFill([
            'payment_status' => $paid ? PaymentStatus::Paid : PaymentStatus::Unpaid,
            'paid_at' => $paid ? now() : null,
            'payment_method' => 'cash',
        ])->save();
        $this->signals->bump($order->shop);

        return back();
    }

    public function delivered(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);

        $order->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => now()])->save();
        $this->signals->bumpOrder($order);

        return back();
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $order->forceFill(['status' => OrderStatus::Cancelled, 'cancel_reason' => $data['reason']])->save();
        $order->items->each(fn (OrderItem $i) => $i->printJobs()->where('status', 'queued')->delete());
        $this->signals->bumpOrder($order);

        return back();
    }

    /** "দাম ঠিক করা" — override the total, or reset to the automatic price. */
    public function price(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $data = $request->validate(['total' => ['nullable', 'numeric', 'min:0', 'max:1000000']]);

        if ($data['total'] === null) {
            $order->total_overridden = false;
            $order->save();
            $this->pricing->priceOrder($order);
        } else {
            $order->forceFill(['total' => Money::toPaisa($data['total']), 'total_overridden' => true])->save();
        }

        $this->signals->bumpOrder($order);

        return back();
    }

    /** Reprint the whole order or chosen items; delivered orders come back to the board. */
    public function reprint(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $data = $request->validate(['items' => ['nullable', 'array'], 'items.*' => ['integer']]);

        if (in_array($order->status, [OrderStatus::Delivered, OrderStatus::Ready], true)) {
            $order->forceFill(['status' => OrderStatus::Review, 'delivered_at' => null])->save();
        }

        $items = $order->items->when(! empty($data['items']), fn ($c) => $c->whereIn('id', $data['items']));

        foreach ($items as $item) {
            if ($item->print_path && $item->processing_status === ProcessingStatus::Ready) {
                $this->printing->queue($item, $request->user());
            }
        }

        return back();
    }
}
