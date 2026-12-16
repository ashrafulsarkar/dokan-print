<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PrintJobStatus;
use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Credit\OrderCreditRequest;
use App\Models\CreditCustomer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Counters;
use App\Services\Credit\CreditLedger;
use App\Services\Photos\SavedPhotoService;
use App\Services\Printing\PrintPricing;
use App\Services\Printing\PrintService;
use App\Services\SignalService;
use App\Support\Money;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Whole-order actions (§8.1): print all, problem, paid, ready, delivered, cancel, reopen, keep photos, price, reprint. */
class OrderActionController extends Controller
{
    public function __construct(
        private PrintService $printing,
        private PrintPricing $pricing,
        private SignalService $signals,
        private CreditLedger $ledger,
        private SavedPhotoService $savedPhotos,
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

    /** Move the order to another counter (Phase 5); queued prints follow it. */
    public function counter(Request $request, Order $order, Counters $counters): RedirectResponse
    {
        $this->authorize('update', $order);
        $data = $request->validate(['counter_id' => ['nullable', 'integer']]);

        $order->forceFill(['counter_id' => $counters->resolve($order->shop, $data['counter_id'] ?? null)])->save();
        $this->signals->bumpOrder($order);

        return back();
    }

    public function paid(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $paid = $request->boolean('paid', true);

        // Paid in cash after all: the order comes off the credit ledger.
        $this->ledger->removeOrderCharge($order);

        $order->forceFill([
            'payment_status' => $paid ? PaymentStatus::Paid : PaymentStatus::Unpaid,
            'paid_amount' => $paid ? $order->total : 0,
            'paid_at' => $paid ? now() : null,
            'payment_method' => 'cash',
        ])->save();
        $this->signals->bump($order->shop);

        return back();
    }

    /**
     * "রেডি" by hand: the shop printed without the agent (none paired, or from the
     * downloaded file). Prints still waiting in the queue are dropped so they do not come
     * out later; the customer is told it is ready (Order model).
     */
    public function ready(Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        abort_unless(in_array($order->status, OrderStatus::open(), true) && $order->status !== OrderStatus::Ready, 422);

        $order->items->each(fn (OrderItem $i) => $i->printJobs()->where('status', PrintJobStatus::Queued)->delete());
        $order->forceFill(['status' => OrderStatus::Ready, 'problem_message' => null])->save();
        $this->savedPhotos->capture($order);
        $this->signals->bumpOrder($order);

        return back();
    }

    public function delivered(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);

        $order->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => now()])->save();
        // Digital-only photos (Teletalk) are never "printed"; keep them once handed over.
        $this->savedPhotos->capture($order);
        $this->signals->bumpOrder($order);

        return back();
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $order->forceFill(['status' => OrderStatus::Cancelled, 'cancel_reason' => $data['reason']])->save();
        $this->ledger->removeOrderCharge($order);
        $order->items->each(fn (OrderItem $i) => $i->printJobs()->where('status', 'queued')->delete());
        $this->signals->bumpOrder($order);

        return back();
    }

    /**
     * "আবার খুলুন" from past orders: a delivered or cancelled order goes back to the
     * board's new column, so the shop can print, edit or hand it over again.
     */
    public function reopen(Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        abort_unless(in_array($order->status, [OrderStatus::Delivered, OrderStatus::Cancelled], true), 422);

        $order->forceFill(['status' => OrderStatus::Review, 'delivered_at' => null, 'cancel_reason' => null])->save();
        $this->signals->bumpOrder($order);

        $token = app()->getLocale() === 'bn' ? Money::bnDigits((string) $order->token_no) : (string) $order->token_no;
        Inertia::flash('toast', ['type' => 'success', 'message' => __('orders.reopened', ['token' => $token])]);

        return back();
    }

    /**
     * "ছবি রাখুন" from the shop: the customer asked at the counter instead of ticking the
     * box on their phone. Same rules as their own consent (§8.11): kept for the shop's
     * saved-photo days from the order, under this mobile number. Photos already processed
     * are kept now; the rest when the order is ready.
     */
    public function keepPhotos(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $request->merge(['phone' => Phone::normalize((string) $request->input('phone'))]);
        $data = $request->validate(['phone' => ['required', 'string', 'regex:/^01[3-9]\d{8}$/']]);

        $days = max(1, min(30, (int) $order->shop->saved_photo_days));
        $daysText = app()->getLocale() === 'bn' ? Money::bnDigits((string) $days) : (string) $days;

        if ($order->created_at->copy()->addDays($days)->isPast()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('orders.keep_photos.too_old', ['days' => $daysText])]);

            return back();
        }

        $order->forceFill(['customer_phone' => $data['phone'], 'keep_photos' => true])->save();
        $kept = $this->savedPhotos->capture($order);
        $this->signals->bumpOrder($order);

        Inertia::flash('toast', ['type' => 'success', 'message' => $kept > 0
            ? __('orders.keep_photos.kept', ['days' => $daysText])
            : __('orders.keep_photos.later')]);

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

        $this->ledger->syncOrder($order->refresh());

        $this->signals->bumpOrder($order);

        return back();
    }

    /** "বাকিতে" — charge the order to a credit customer, adding them on the spot if new (§8.10). */
    public function credit(OrderCreditRequest $request, Order $order): RedirectResponse
    {
        $data = $request->validated();

        $customer = ! empty($data['credit_customer_id'])
            ? CreditCustomer::query()->findOrFail($data['credit_customer_id'])
            : CreditCustomer::query()->firstOrCreate(
                ['shop_id' => $order->shop_id, 'phone' => $data['phone']],
                ['name' => $data['name'], 'organization' => $data['organization'] ?? null],
            );

        $result = $this->ledger->chargeOrder($order, $customer, $request->user());

        if ($result['over_limit']) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('credit.over_limit', [
                'balance' => Money::format($customer->balance),
                'limit' => Money::format((int) $customer->credit_limit),
            ])]);
        }

        return back();
    }

    public function uncredit(Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $this->ledger->removeOrderCharge($order);
        $this->signals->bump($order->shop);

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
            if ($item->print_path && $item->processing_status === ProcessingStatus::Ready && ! $item->isCombinedMember()) {
                $this->printing->queue($item, $request->user());
            }
        }

        return back();
    }
}
