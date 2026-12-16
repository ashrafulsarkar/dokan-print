<?php

namespace App\Services\Payments;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\ShopBkashSetting;
use App\Models\User;
use App\Services\Credit\CreditLedger;
use App\Services\SignalService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Customers paying a shop with bKash (§17 ফেজ ৪), always optional — cash at the counter
 * stays the default. Two ways, both straight to the shop:
 *  - online: bKash Tokenized Checkout with the shop's merchant account, confirmed by bKash;
 *  - manual: send to the shop's bKash number and type the TrxID; the shop confirms it.
 */
class CustomerPayments
{
    public function __construct(
        private BkashCheckout $checkout,
        private SignalService $signals,
        private CreditLedger $ledger,
    ) {}

    public function settings(Order $order): ?ShopBkashSetting
    {
        return ShopBkashSetting::withoutGlobalScopes()->where('shop_id', $order->shop_id)->first();
    }

    /** What the status page shows; null when there is nothing to pay online. */
    public function options(Order $order): ?array
    {
        if ($order->payment_status === PaymentStatus::Paid && $order->payment_method === 'bkash') {
            return ['paid' => true];
        }

        if (! $this->payable($order)) {
            return null;
        }

        $bkash = $this->settings($order);
        $latest = OrderPayment::withoutGlobalScopes()->where('order_id', $order->id)
            ->where('method', 'bkash_manual')->latest('id')->first();

        return [
            'paid' => false,
            'amount' => Money::short($order->amountDue()),
            'received' => $order->paid_amount > 0 ? Money::short($order->amountReceived()) : null,
            'checkout' => $bkash->hasCheckout(),
            'manual' => $bkash->hasNumber() ? ['number' => $bkash->number, 'type' => $bkash->number_type] : null,
            'pending' => $latest?->status === OrderPaymentStatus::Pending ? ['trx_id' => $latest->trx_id] : null,
            'rejected' => $latest?->status === OrderPaymentStatus::Rejected,
        ];
    }

    public function payable(Order $order): bool
    {
        if ($order->amountDue() <= 0 || $order->payment_status !== PaymentStatus::Unpaid || $order->status === OrderStatus::Cancelled) {
            return false;
        }

        if (! $order->shop->plan()->allows('online_payment')) {
            return false;
        }

        $bkash = $this->settings($order);

        return $bkash !== null && ($bkash->hasCheckout() || $bkash->hasNumber());
    }

    /** Start bKash checkout; returns the bKash page to send the customer to. */
    public function startCheckout(Order $order): string
    {
        $bkash = $this->settings($order);
        abort_unless($this->payable($order) && $bkash->hasCheckout(), 404);

        $payment = OrderPayment::withoutGlobalScopes()->create([
            'shop_id' => $order->shop_id,
            'order_id' => $order->id,
            'method' => 'bkash_checkout',
            'amount' => $order->amountDue(),
        ]);

        try {
            $session = $this->checkout->create($bkash, $payment, route('customer.pay.bkash.callback'));
        } catch (Throwable $e) {
            report($e);
            $this->checkout->forgetToken($bkash);
            $payment->update(['status' => OrderPaymentStatus::Failed]);

            throw ValidationException::withMessages(['payment' => __('ui.pay.failed')]);
        }

        $payment->update(['gateway_ref' => $session['payment_id']]);

        return $session['url'];
    }

    /** bKash sends the customer back here. Returns the order and whether this payment went through. */
    public function callback(string $paymentId, string $status): ?array
    {
        $payment = OrderPayment::withoutGlobalScopes()->where('gateway_ref', $paymentId)->where('method', 'bkash_checkout')->first();

        if (! $payment) {
            return null;
        }

        $order = $payment->order;

        if ($payment->status === OrderPaymentStatus::Paid) {
            return [$order, true];
        }

        if ($status !== 'success') {
            $payment->update(['status' => OrderPaymentStatus::Failed]);

            return [$order, false];
        }

        $result = $this->checkout->execute($this->settings($order), $paymentId);
        $amountOk = $result && (int) round(((float) ($result['amount'] ?? 0)) * 100) === $payment->amount;

        if (! $amountOk) {
            $payment->update(['status' => OrderPaymentStatus::Failed, 'raw' => $result]);

            return [$order, false];
        }

        $paid = DB::transaction(function () use ($payment, $order, $result) {
            $fresh = OrderPayment::withoutGlobalScopes()->lockForUpdate()->find($payment->id);

            if ($fresh->status === OrderPaymentStatus::Paid) {
                return true;
            }

            $fresh->update(['status' => OrderPaymentStatus::Paid, 'trx_id' => $result['trxID'], 'raw' => $result, 'decided_at' => now()]);
            $this->received($order, $fresh->amount);

            return true;
        });

        return [$order->refresh(), $paid];
    }

    /** "I sent money": the TrxID waits for the shop. */
    public function submitTrx(Order $order, string $trxId, string $sender): OrderPayment
    {
        $bkash = $this->settings($order);
        abort_unless($this->payable($order) && $bkash->hasNumber(), 404);

        $pending = OrderPayment::withoutGlobalScopes()->where('order_id', $order->id)
            ->where('status', OrderPaymentStatus::Pending)->where('method', 'bkash_manual')->exists();

        if ($pending) {
            throw ValidationException::withMessages(['trx_id' => __('ui.pay.already_pending')]);
        }

        $used = OrderPayment::withoutGlobalScopes()->where('shop_id', $order->shop_id)->where('trx_id', $trxId)->exists();

        if ($used) {
            throw ValidationException::withMessages(['trx_id' => __('ui.pay.trx_used')]);
        }

        $payment = OrderPayment::withoutGlobalScopes()->create([
            'shop_id' => $order->shop_id,
            'order_id' => $order->id,
            'method' => 'bkash_manual',
            'amount' => $order->amountDue(),
            'trx_id' => $trxId,
            'sender_number' => $sender,
        ]);
        $this->signals->bump($order->shop);

        return $payment;
    }

    /** The shop checked its bKash app: the money came (or not). */
    public function decide(OrderPayment $payment, User $by, bool $accept): void
    {
        abort_unless($payment->method === 'bkash_manual' && $payment->status === OrderPaymentStatus::Pending, 422);

        DB::transaction(function () use ($payment, $by, $accept) {
            // A double click must not count the same money twice.
            $locked = OrderPayment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);
            abort_unless($locked->status === OrderPaymentStatus::Pending, 422);

            $payment->update([
                'status' => $accept ? OrderPaymentStatus::Paid : OrderPaymentStatus::Rejected,
                'decided_by' => $by->id,
                'decided_at' => now(),
            ]);

            if ($accept) {
                $this->received($payment->order, $payment->amount);
            }
        });

        $this->signals->bumpOrder($payment->order);
    }

    /**
     * Money came in. The order is paid only when everything received covers its total now:
     * it can have grown since this payment was started. Call inside a transaction.
     */
    private function received(Order $order, int $amount): void
    {
        $fresh = Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);

        if ($fresh->payment_status !== PaymentStatus::Paid) {
            $fresh->forceFill(['paid_amount' => $fresh->paid_amount + $amount]);

            if ($fresh->amountDue() === 0) {
                $this->ledger->removeOrderCharge($fresh);
                $fresh->forceFill(['payment_status' => PaymentStatus::Paid, 'paid_at' => now(), 'payment_method' => 'bkash']);
            }

            $fresh->save();
            $this->ledger->syncOrder($fresh);
        }

        $order->refresh();
        $this->signals->bumpOrder($order);
    }
}
