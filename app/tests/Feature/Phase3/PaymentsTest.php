<?php

use App\Enums\BillingCycle;
use App\Enums\PaymentGatewayType;
use App\Enums\SubscriptionPaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\CheckoutService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    fakeStorage();
    Notification::fake();
    [$this->shop, $this->owner] = makeShop();
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    $this->checkout = app(CheckoutService::class);
    $this->pro = Plan::query()->where('slug', 'pro')->first();
    $this->business = Plan::query()->where('slug', 'business')->first();
});

function manualPay($test, Plan $plan, string $cycle = 'monthly', array $extra = []): TestResponse
{
    return $test->actingAs($test->owner)->post(route('billing.manual'), [
        'plan_id' => $plan->id,
        'cycle' => $cycle,
        'gateway' => 'manual_bkash',
        'transaction_id' => $extra['trx'] ?? 'TRX'.random_int(100000, 999999),
        'sender_number' => $extra['sender'] ?? '01811111111',
        'coupon' => $extra['coupon'] ?? null,
    ]);
}

test('prices come from PlanPricing; coupons take percent or fixed amounts off', function () {
    $q = $this->checkout->quote($this->shop, $this->pro, BillingCycle::Monthly);
    expect($q->total())->toBe(59900);

    $q = $this->checkout->quote($this->shop, $this->pro, BillingCycle::Yearly);
    expect($q->total())->toBe(575000); // 599 × 12 × 0.8 → nearest 10

    Coupon::create(['code' => 'EID10', 'type' => 'percent', 'value' => 10]);
    Coupon::create(['code' => 'TK100', 'type' => 'fixed', 'value' => 10000]);
    expect($this->checkout->quote($this->shop, $this->pro, BillingCycle::Monthly, 'eid10')->total())->toBe(53910)
        ->and($this->checkout->quote($this->shop, $this->pro, BillingCycle::Monthly, 'TK100')->total())->toBe(49900);

    $this->actingAs($this->owner)
        ->getJson(route('billing.quote', ['plan_id' => $this->pro->id, 'cycle' => 'monthly', 'coupon' => 'TK100']))
        ->assertOk()->assertJson(['total_paisa' => 49900]);
});

test('coupon rules: expiry, uses, plan and cycle, first payment only', function () {
    Coupon::create(['code' => 'OLD', 'type' => 'percent', 'value' => 10, 'expires_at' => now()->subDay()]);
    Coupon::create(['code' => 'FULL', 'type' => 'percent', 'value' => 10, 'max_uses' => 1, 'used_count' => 1]);
    Coupon::create(['code' => 'BIZ', 'type' => 'percent', 'value' => 10, 'plan_ids' => [$this->business->id]]);
    Coupon::create(['code' => 'YEAR', 'type' => 'percent', 'value' => 10, 'billing_cycles' => ['yearly']]);
    Coupon::create(['code' => 'FIRST', 'type' => 'percent', 'value' => 10, 'first_payment_only' => true]);

    foreach (['OLD' => 'expired', 'FULL' => 'used_up', 'BIZ' => 'not_for_plan', 'YEAR' => 'not_for_plan', 'NOPE' => 'invalid'] as $code => $why) {
        expect(fn () => $this->checkout->quote($this->shop, $this->pro, BillingCycle::Monthly, $code))
            ->toThrow(ValidationException::class, __('billing.coupon.'.$why));
    }

    expect($this->checkout->quote($this->shop, $this->pro, BillingCycle::Monthly, 'FIRST')->discount)->toBe(5990);
    manualPay($this, $this->pro);
    $this->checkout->approve(Payment::withoutGlobalScopes()->sole(), $this->admin);
    expect(fn () => $this->checkout->quote($this->shop, $this->pro, BillingCycle::Monthly, 'FIRST'))
        ->toThrow(ValidationException::class, __('billing.coupon.first_only'));
});

test('a manual payment waits for the admin; approval starts the plan and writes the invoice', function () {
    $trialEnd = $this->shop->subscription->trial_ends_at;

    manualPay($this, $this->pro, 'monthly', ['trx' => 'abc123xyz'])->assertSessionHasNoErrors()->assertRedirect();
    $payment = Payment::withoutGlobalScopes()->sole();

    expect($payment->status)->toBe(SubscriptionPaymentStatus::Pending)
        ->and($payment->transaction_id)->toBe('ABC123XYZ')
        ->and($payment->amount)->toBe(59900)
        ->and($this->shop->fresh()->subscription->isTrial())->toBeTrue();

    // The same TrxID cannot be used again.
    manualPay($this, $this->pro, 'monthly', ['trx' => 'ABC123XYZ'])->assertSessionHasErrors('transaction_id');

    $this->checkout->approve($payment, $this->admin);

    $sub = $this->shop->fresh()->subscription;
    expect($sub->status)->toBe(SubscriptionStatus::Active)
        ->and($sub->price_paid)->toBe(59900)
        // Trial days left are kept: the paid month starts after the trial would have ended.
        ->and($sub->current_period_end->diffInMinutes($trialEnd->addMonthNoOverflow(), true))->toBeLessThan(5);

    $invoice = Invoice::withoutGlobalScopes()->sole();
    expect($invoice->number)->toBe('DP-'.now()->year.'-000001')
        ->and($invoice->total)->toBe(59900);

    $pdf = $this->actingAs($this->owner)->get(route('billing.invoice', $invoice))->assertOk();
    expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');

    // Another shop cannot open it.
    [, $otherOwner] = makeShop();
    $this->actingAs($otherOwner)->get(route('billing.invoice', $invoice))->assertNotFound();
});

test('rejecting a manual payment changes nothing; staff cannot pay', function () {
    manualPay($this, $this->pro);
    $payment = Payment::withoutGlobalScopes()->sole();
    $this->checkout->reject($payment, $this->admin, 'TrxID not found');

    expect($payment->fresh()->status)->toBe(SubscriptionPaymentStatus::Failed)
        ->and($this->shop->fresh()->subscription->isTrial())->toBeTrue()
        ->and(Invoice::withoutGlobalScopes()->count())->toBe(0);

    $staff = makeStaff($this->shop);
    $this->actingAs($staff)->post(route('billing.manual'), [
        'plan_id' => $this->pro->id, 'cycle' => 'monthly', 'gateway' => 'manual_nagad',
        'transaction_id' => 'ZZZ999888', 'sender_number' => '01711111111',
    ])->assertForbidden();
});

test('renewing the same plan adds a period after the current one; old price stays until then', function () {
    $shop = putOnPlan($this->shop, 'pro');
    $end = $shop->subscription->current_period_end;

    // Admin raises the price; the shop keeps what it paid until it renews.
    $this->pro->update(['monthly_price' => 69900]);
    $before = $shop->subscription->price_paid;
    expect($shop->fresh()->subscription->price_paid)->toBe($before);

    manualPay($this, $this->pro->fresh());
    $payment = Payment::withoutGlobalScopes()->sole();
    expect($payment->amount)->toBe(69900);
    $this->checkout->approve($payment, $this->admin);

    $sub = $shop->fresh()->subscription;
    expect($sub->current_period_end->diffInMinutes($end->addMonthNoOverflow(), true))->toBeLessThan(2)
        ->and($sub->price_paid)->toBe(69900);

    $invoice = Invoice::withoutGlobalScopes()->sole();
    expect($invoice->period_start->toDateString())->toBe($end->timezone(config('app.timezone'))->toDateString());
});

test('upgrading mid-period starts the new plan now and credits the unused value', function () {
    $shop = $this->shop;
    manualPay($this, $this->pro, 'monthly', ['trx' => 'PROPAID01']);
    $this->checkout->approve(Payment::withoutGlobalScopes()->sole(), $this->admin);
    $shop->refresh();
    // Spend the trial and half of the paid month.
    $paidStart = $shop->subscription->current_period_start;
    $this->travelTo($shop->subscription->current_period_end->subDays(15));

    manualPay($this, $this->business, 'monthly', ['trx' => 'BIZPAID01']);
    $this->checkout->approve(Payment::withoutGlobalScopes()->where('transaction_id', 'BIZPAID01')->sole(), $this->admin);

    $sub = $shop->fresh()->subscription;
    expect($sub->plan->slug)->toBe('business');
    // ~15 days of Pro (≈৳300) buys ≈9 days of Business (৳999/month) on top of the month.
    $extraDays = now()->addMonthNoOverflow()->diffInDays($sub->current_period_end);
    expect($extraDays)->toBeGreaterThan(7)->toBeLessThan(11);
});

test('a 100% coupon activates at once without a TrxID check', function () {
    Coupon::create(['code' => 'FREE', 'type' => 'percent', 'value' => 100]);
    manualPay($this, $this->pro, 'monthly', ['coupon' => 'FREE'])->assertSessionHasNoErrors();

    $payment = Payment::withoutGlobalScopes()->sole();
    expect($payment->status)->toBe(SubscriptionPaymentStatus::Paid)
        ->and($payment->gateway)->toBe(PaymentGatewayType::Coupon)
        ->and($payment->amount)->toBe(0)
        ->and(Coupon::query()->first()->used_count)->toBe(1);
});

test('SSLCommerz: the owner is sent to the gateway; only a verified callback activates', function () {
    config(['services.sslcommerz.store_id' => 'test', 'services.sslcommerz.store_password' => 'secret']);
    Http::fake([
        'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/abc']),
        'sandbox.sslcommerz.com/validator/*' => function ($request) {
            $payment = Payment::withoutGlobalScopes()->latest('id')->first();
            $amount = $request['val_id'] === 'tampered' ? '1.00' : number_format($payment->amount / 100, 2, '.', '');

            return Http::response(['status' => 'VALID', 'tran_id' => $payment->transaction_id, 'currency_type' => 'BDT', 'currency_amount' => $amount]);
        },
    ]);

    $this->actingAs($this->owner)
        ->post(route('billing.online'), ['plan_id' => $this->pro->id, 'cycle' => 'monthly'], ['X-Inertia' => 'true'])
        ->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://sandbox.sslcommerz.com/pay/abc');

    $payment = Payment::withoutGlobalScopes()->sole();
    expect($payment->gateway)->toBe(PaymentGatewayType::Sslcommerz)->and($payment->status)->toBe(SubscriptionPaymentStatus::Pending);

    // A forged "success" with the wrong amount does nothing.
    auth()->logout();
    $this->post(route('payments.sslcommerz.return', 'success'), ['tran_id' => $payment->transaction_id, 'val_id' => 'tampered'])
        ->assertRedirect(route('billing'));
    expect($payment->fresh()->status)->toBe(SubscriptionPaymentStatus::Pending);

    // The real one — the browser return and the IPN both arrive; one invoice.
    $this->post(route('payments.sslcommerz.return', 'success'), ['tran_id' => $payment->transaction_id, 'val_id' => 'ok'])->assertRedirect();
    $this->post(route('payments.sslcommerz.ipn'), ['tran_id' => $payment->transaction_id, 'val_id' => 'ok'])->assertOk();

    expect($payment->fresh()->status)->toBe(SubscriptionPaymentStatus::Paid)
        ->and(Invoice::withoutGlobalScopes()->count())->toBe(1)
        ->and($this->shop->fresh()->subscription->status)->toBe(SubscriptionStatus::Active);
});

test('a refund is marked by the admin and logged', function () {
    manualPay($this, $this->pro);
    $payment = $this->checkout->approve(Payment::withoutGlobalScopes()->sole(), $this->admin);
    $this->checkout->markRefunded($payment, $this->admin);

    expect($payment->fresh()->status)->toBe(SubscriptionPaymentStatus::Refunded)
        ->and(AuditLog::query()->pluck('action')->all())->toBe(['payment.approved', 'payment.refunded']);
});
