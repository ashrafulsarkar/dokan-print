<?php

namespace App\Services\Billing;

use App\Enums\BillingCycle;
use App\Enums\PaymentGatewayType;
use App\Enums\SubscriptionPaymentStatus;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Shop;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Referrals\ReferralService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buying a plan (§10.4): price with coupon, manual bKash/Nagad payments the super admin
 * approves, online gateway payments, and one place where a paid payment takes effect
 * (subscription, invoice, coupon count, referral reward).
 */
class CheckoutService
{
    public function __construct(
        private PlanPricing $pricing,
        private SubscriptionService $subscriptions,
        private InvoiceService $invoices,
        private ReferralService $referrals,
        private AuditLogger $audit,
    ) {}

    /** Plan price for the cycle, minus a valid coupon. Throws on a bad coupon code. */
    public function quote(Shop $shop, Plan $plan, BillingCycle $cycle, ?string $couponCode = null): Quote
    {
        if (! $plan->is_active || ! $plan->is_visible) {
            // Hidden plans: current subscribers may renew, nobody new may buy (§11.2).
            $current = $shop->subscriptions()->latest('id')->first();
            abort_unless($plan->is_active && $current?->plan_id === $plan->id, 422, __('billing.plan_unavailable'));
        }

        $subtotal = $this->pricing->priceFor($plan, $cycle);
        $coupon = $couponCode !== null && trim($couponCode) !== '' ? $this->coupon($shop, $plan, $cycle, $couponCode) : null;

        return new Quote($plan, $cycle, $subtotal, $coupon?->discountOn($subtotal) ?? 0, $coupon);
    }

    public function coupon(Shop $shop, Plan $plan, BillingCycle $cycle, string $code): Coupon
    {
        $coupon = Coupon::query()->whereRaw('upper(code) = ?', [mb_strtoupper(trim($code))])->first();
        $fail = fn (string $why) => throw ValidationException::withMessages(['coupon' => __('billing.coupon.'.$why)]);

        if (! $coupon || ! $coupon->is_active) {
            $fail('invalid');
        }
        if ($coupon->expires_at?->isPast()) {
            $fail('expired');
        }
        if ($coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses) {
            $fail('used_up');
        }
        if (! $coupon->appliesTo($plan, $cycle)) {
            $fail('not_for_plan');
        }
        if ($coupon->first_payment_only && $this->hadFirstPayment($shop)) {
            $fail('first_only');
        }

        return $coupon;
    }

    /** A pending payment for a plan; nothing changes until it is paid. */
    public function create(Shop $shop, Quote $quote, PaymentGatewayType $gateway, array $extra = []): Payment
    {
        return Payment::withoutGlobalScopes()->create([
            'shop_id' => $shop->id,
            'plan_id' => $quote->plan->id,
            'billing_cycle' => $quote->cycle,
            'subtotal' => $quote->subtotal,
            'discount' => $quote->discount,
            'amount' => $quote->total(),
            'currency' => 'BDT',
            'gateway' => $gateway,
            'status' => SubscriptionPaymentStatus::Pending,
            'coupon_id' => $quote->coupon?->id,
        ] + $extra);
    }

    /**
     * Manual bKash/Nagad: the shop sent money and gives the TrxID; the super admin checks
     * it against the statement and approves (§10.4, §11.5). A TrxID is accepted once.
     */
    public function submitManual(Shop $shop, Quote $quote, PaymentGatewayType $gateway, string $trxId, string $sender): Payment
    {
        abort_unless($gateway->isManual(), 422);
        $trxId = mb_strtoupper(trim($trxId));

        $taken = Payment::withoutGlobalScopes()
            ->where('transaction_id', $trxId)
            ->whereIn('gateway', [PaymentGatewayType::ManualBkash, PaymentGatewayType::ManualNagad])
            ->whereIn('status', [SubscriptionPaymentStatus::Pending, SubscriptionPaymentStatus::Paid])
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['transaction_id' => __('billing.trx_used')]);
        }

        if ($quote->total() === 0) {
            return $this->completeFree($shop, $quote);
        }

        return $this->create($shop, $quote, $gateway, ['transaction_id' => $trxId, 'sender_number' => $sender]);
    }

    /** A 100% coupon: nothing to pay, the plan starts at once. */
    public function completeFree(Shop $shop, Quote $quote): Payment
    {
        abort_unless($quote->total() === 0, 422);

        return DB::transaction(fn () => $this->complete($this->create($shop, $quote, PaymentGatewayType::Coupon)));
    }

    public function approve(Payment $payment, User $admin): Payment
    {
        abort_unless($payment->status === SubscriptionPaymentStatus::Pending, 422, __('billing.not_pending'));

        $payment->forceFill(['approved_by' => $admin->id])->save();
        $this->audit->log('payment.approved', $payment, ['status' => 'pending'], ['status' => 'paid'], $admin, $payment->shop_id);

        return $this->complete($payment);
    }

    public function reject(Payment $payment, User $admin, string $reason): Payment
    {
        abort_unless($payment->status === SubscriptionPaymentStatus::Pending, 422, __('billing.not_pending'));

        $payment->forceFill(['status' => SubscriptionPaymentStatus::Failed, 'rejected_reason' => $reason, 'approved_by' => $admin->id])->save();
        $this->audit->log('payment.rejected', $payment, ['status' => 'pending'], ['status' => 'failed', 'reason' => $reason], $admin, $payment->shop_id);

        return $payment;
    }

    /**
     * Marked as refunded (§11.5). The money goes back outside the app; the subscription is
     * not shortened automatically — the admin changes the plan or end date if needed.
     */
    public function markRefunded(Payment $payment, User $admin): Payment
    {
        abort_unless($payment->status === SubscriptionPaymentStatus::Paid, 422, __('billing.not_paid'));

        $payment->forceFill(['status' => SubscriptionPaymentStatus::Refunded, 'refunded_at' => now()])->save();
        $this->audit->log('payment.refunded', $payment, ['status' => 'paid'], ['status' => 'refunded'], $admin, $payment->shop_id);

        return $payment;
    }

    /**
     * The payment is paid: extend or change the subscription, write the invoice, count
     * the coupon and reward a referral. Safe to call twice (gateway callback + IPN).
     */
    public function complete(Payment $payment, array $gatewayPayload = []): Payment
    {
        return DB::transaction(function () use ($payment, $gatewayPayload) {
            $payment = Payment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status === SubscriptionPaymentStatus::Paid) {
                return $payment;
            }

            abort_if($payment->status === SubscriptionPaymentStatus::Refunded, 422);

            $coupon = $payment->coupon_id ? Coupon::query()->lockForUpdate()->find($payment->coupon_id) : null;

            // Two free checkouts at the same moment both passed the quote; with the coupon
            // locked only the first one still fits. Money already received is always honoured.
            if ($coupon && $payment->amount === 0) {
                $why = match (true) {
                    $coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses => 'used_up',
                    $coupon->first_payment_only && $this->hadFirstPayment($payment->shop()->withoutGlobalScopes()->firstOrFail()) => 'first_only',
                    default => null,
                };

                if ($why) {
                    throw ValidationException::withMessages(['coupon' => __('billing.coupon.'.$why)]);
                }
            }

            $payment->forceFill([
                'status' => SubscriptionPaymentStatus::Paid,
                'paid_at' => now(),
                'gateway_payload' => $gatewayPayload ?: $payment->gateway_payload,
            ])->save();

            [$subscription, $paidFrom] = $this->subscriptions->activate($payment);

            $coupon?->increment('used_count');

            $this->invoices->create($payment, $paidFrom, $subscription->current_period_end);

            if ($payment->amount > 0) {
                $this->referrals->qualify($payment->shop()->withoutGlobalScopes()->first(), $payment);
            }

            return $payment->fresh();
        });
    }

    /**
     * Has this shop used up its "first payment"? A free one (100% coupon) counts too, and so
     * does a manual payment with a coupon that still waits for approval.
     */
    public function hadFirstPayment(Shop $shop): bool
    {
        return Payment::withoutGlobalScopes()->where('shop_id', $shop->id)
            ->where('gateway', '!=', PaymentGatewayType::Admin)
            ->where(fn ($q) => $q
                ->where('status', SubscriptionPaymentStatus::Paid)
                ->orWhere(fn ($q) => $q->where('status', SubscriptionPaymentStatus::Pending)
                    ->whereNotNull('coupon_id')
                    ->whereIn('gateway', [PaymentGatewayType::ManualBkash, PaymentGatewayType::ManualNagad])))
            ->exists();
    }
}
