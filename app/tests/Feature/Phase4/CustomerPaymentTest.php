<?php

use App\Enums\OrderPaymentStatus;
use App\Enums\PaymentStatus;
use App\Models\OrderPayment;
use App\Models\ShopBkashSetting;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
| Customers paying the shop with bKash (fake bKash responses).
*/

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop(['name' => 'Rahim Print']);
    $this->shop = putOnPlan($this->shop, 'pro');
    $this->order = quickOrder($this->shop);
    $this->order->forceFill(['total' => 4500])->save(); // ৳45
});

function bkashNumber($shop, array $extra = []): ShopBkashSetting
{
    return ShopBkashSetting::withoutGlobalScopes()->create(['shop_id' => $shop->id, 'number' => '01711000000', 'number_type' => 'personal'] + $extra);
}

function bkashMerchant($shop): ShopBkashSetting
{
    return ShopBkashSetting::withoutGlobalScopes()->create([
        'shop_id' => $shop->id, 'app_key' => 'KEY-1234', 'app_secret' => 'SECRET', 'username' => 'shopuser', 'password' => 'shoppass', 'sandbox' => true,
    ]);
}

function fakeBkash(string $amount = '45.00', string $status = 'Completed'): void
{
    Http::fake([
        'tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'ID-TOKEN', 'expires_in' => 3600]),
        'tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'PAY123', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PAY123']),
        'tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/execute' => Http::response(['statusCode' => '0000', 'paymentID' => 'PAY123', 'trxID' => 'BKX12345AB', 'transactionStatus' => $status, 'amount' => $amount]),
        'tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/payment/status' => Http::response(['statusCode' => '0000', 'paymentID' => 'PAY123', 'transactionStatus' => 'Initiated', 'amount' => $amount]),
    ]);
}

function statusPayment($test): ?array
{
    return $test->getJson(route('customer.order.status', $test->order->public_id))->json('payment');
}

test('bKash is offered only with the plan feature, settings and a known unpaid total', function () {
    expect(statusPayment($this))->toBeNull(); // no settings yet

    bkashNumber($this->shop);
    expect(statusPayment($this))->toMatchArray(['paid' => false, 'checkout' => false, 'manual' => ['number' => '01711000000', 'type' => 'personal']]);

    setPlanFeature('pro', 'online_payment', 'false');
    expect(statusPayment($this))->toBeNull();
    setPlanFeature('pro', 'online_payment', 'true');

    $this->order->forceFill(['total' => 0])->save();
    expect(statusPayment($this))->toBeNull();

    $this->order->forceFill(['total' => 4500, 'payment_status' => PaymentStatus::Paid, 'payment_method' => 'cash'])->save();
    expect(statusPayment($this))->toBeNull();
});

test('a customer sends money, types the TrxID, and the shop confirms it', function () {
    bkashNumber($this->shop);

    $this->postJson(route('customer.pay.trx', $this->order->public_id), ['trx_id' => ' bkx 98765 ab ', 'sender_number' => '+880 1812-345678'])
        ->assertOk()->assertJsonPath('pending.trx_id', 'BKX98765AB');

    $payment = OrderPayment::withoutGlobalScopes()->sole();
    expect($payment->status)->toBe(OrderPaymentStatus::Pending)
        ->and($payment->amount)->toBe(4500)
        ->and($payment->sender_number)->toBe('01812345678');

    // A second claim while one waits is refused.
    $this->postJson(route('customer.pay.trx', $this->order->public_id), ['trx_id' => 'BKX11111AB', 'sender_number' => '01812345678'])
        ->assertUnprocessable()->assertJsonValidationErrors('trx_id');

    // The board shows the claim with buttons.
    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('orders.0.pending_payment.trx_id', 'BKX98765AB'));

    $this->actingAs($this->owner)->post(route('dashboard.order-payments.confirm', $payment))->assertRedirect();

    $order = $this->order->fresh();
    expect($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and($order->payment_method)->toBe('bkash')
        ->and($payment->fresh()->decided_by)->toBe($this->owner->id);

    auth()->logout();
    expect(statusPayment($this))->toBe(['paid' => true]);
});

test('a rejected TrxID lets the customer try again, and a TrxID is used once per shop', function () {
    bkashNumber($this->shop);
    $this->postJson(route('customer.pay.trx', $this->order->public_id), ['trx_id' => 'BKX98765AB', 'sender_number' => '01812345678'])->assertOk();
    $payment = OrderPayment::withoutGlobalScopes()->sole();

    $this->actingAs($this->owner)->post(route('dashboard.order-payments.reject', $payment))->assertRedirect();
    auth()->logout();

    expect($this->order->fresh()->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and(statusPayment($this))->toMatchArray(['rejected' => true, 'pending' => null]);

    $other = quickOrder($this->shop);
    $other->forceFill(['total' => 4500])->save();
    $this->postJson(route('customer.pay.trx', $other->public_id), ['trx_id' => 'BKX98765AB', 'sender_number' => '01812345678'])
        ->assertJsonValidationErrors('trx_id');

    $this->postJson(route('customer.pay.trx', $this->order->public_id), ['trx_id' => 'nope!', 'sender_number' => '123'])
        ->assertJsonValidationErrors(['trx_id', 'sender_number']);
});

test('staff of another shop cannot confirm a payment', function () {
    bkashNumber($this->shop);
    $this->postJson(route('customer.pay.trx', $this->order->public_id), ['trx_id' => 'BKX98765AB', 'sender_number' => '01812345678']);
    $payment = OrderPayment::withoutGlobalScopes()->sole();
    [, $stranger] = makeShop();

    $this->actingAs($stranger)->post(route('dashboard.order-payments.confirm', $payment))->assertNotFound();
    expect($payment->fresh()->status)->toBe(OrderPaymentStatus::Pending);
});

test('online checkout goes to bKash and comes back paid after bKash confirms', function () {
    bkashMerchant($this->shop);
    fakeBkash();

    expect(statusPayment($this))->toMatchArray(['checkout' => true, 'manual' => null]);

    $this->post(route('customer.pay.bkash', $this->order->public_id))
        ->assertRedirect('https://sandbox.payment.bkash.com/?paymentId=PAY123');

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/token/grant') && $r->header('username')[0] === 'shopuser');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/create') && $r['amount'] === '45.00' && $r->header('X-APP-Key')[0] === 'KEY-1234');

    $this->get(route('customer.pay.bkash.callback', ['paymentID' => 'PAY123', 'status' => 'success']))
        ->assertRedirect(route('customer.order', ['publicId' => $this->order->public_id, 'paid' => 1]));

    $order = $this->order->fresh();
    expect($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and($order->payment_method)->toBe('bkash')
        ->and(OrderPayment::withoutGlobalScopes()->sole()->trx_id)->toBe('BKX12345AB');

    // bKash may send the customer back twice; still paid once.
    $this->get(route('customer.pay.bkash.callback', ['paymentID' => 'PAY123', 'status' => 'success']))
        ->assertRedirect(route('customer.order', ['publicId' => $this->order->public_id, 'paid' => 1]));
    expect(OrderPayment::withoutGlobalScopes()->where('status', 'paid')->count())->toBe(1);
});

test('a cancelled, wrong-amount or unconfirmed checkout does not mark the order paid', function (string $status, string $amount, string $txStatus) {
    bkashMerchant($this->shop);
    fakeBkash($amount, $txStatus);
    $this->post(route('customer.pay.bkash', $this->order->public_id));

    $this->get(route('customer.pay.bkash.callback', ['paymentID' => 'PAY123', 'status' => $status]))
        ->assertRedirect(route('customer.order', ['publicId' => $this->order->public_id, 'paid' => 0]));

    expect($this->order->fresh()->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and(OrderPayment::withoutGlobalScopes()->sole()->status)->toBe(OrderPaymentStatus::Failed);
})->with([
    'cancelled on bKash' => ['cancel', '45.00', 'Completed'],
    'amount does not match' => ['success', '1.00', 'Completed'],
    'bKash says not completed' => ['success', '45.00', 'Initiated'],
]);

test('an unknown callback is a 404', function () {
    $this->get(route('customer.pay.bkash.callback', ['paymentID' => 'NOPE', 'status' => 'success']))->assertNotFound();
});

test('the owner saves bKash settings; secrets are encrypted and never sent back', function () {
    $this->actingAs($this->owner)->put(route('shop.payments.update'), [
        'number' => '01711-000000', 'number_type' => 'merchant',
        'app_key' => 'KEY-1234', 'app_secret' => 'SECRET', 'username' => 'u', 'password' => 'p', 'sandbox' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $bkash = ShopBkashSetting::withoutGlobalScopes()->sole();
    expect($bkash->number)->toBe('01711000000')
        ->and($bkash->hasCheckout())->toBeTrue()
        ->and($bkash->getRawOriginal('app_secret'))->not->toBe('SECRET');

    // Blank secret fields keep what is saved.
    $this->actingAs($this->owner)->put(route('shop.payments.update'), ['number' => '', 'number_type' => 'personal', 'app_key' => ''])->assertSessionHasNoErrors();
    expect($bkash->fresh()->hasCheckout())->toBeTrue()->and($bkash->fresh()->number)->toBeNull();

    $this->actingAs($this->owner)->get(route('shop.payments'))
        ->assertInertia(fn ($page) => $page->component('shop/Payments')
            ->where('bkash.has_checkout', true)->where('bkash.app_key_hint', '••••1234')
            ->missing('bkash.app_secret')->missing('bkash.password'));

    $this->actingAs($this->owner)->put(route('shop.payments.update'), ['number_type' => 'personal', 'clear_checkout' => true]);
    expect($bkash->fresh()->hasCheckout())->toBeFalse();
});

test('staff cannot change bKash settings, and plans without online payment cannot save them', function () {
    $staff = makeStaff($this->shop);
    $this->actingAs($staff)->get(route('shop.payments'))->assertForbidden();

    setPlanFeature('pro', 'online_payment', 'false');
    $this->actingAs($this->owner)->get(route('shop.payments'))->assertInertia(fn ($page) => $page->where('allowed', false));
    $this->actingAs($this->owner)->put(route('shop.payments.update'), ['number' => '01711000000', 'number_type' => 'personal'])->assertRedirect();
    expect(ShopBkashSetting::withoutGlobalScopes()->count())->toBe(0);
});
