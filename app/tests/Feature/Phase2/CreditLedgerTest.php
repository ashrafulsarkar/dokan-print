<?php

use App\Enums\PaymentStatus;
use App\Enums\UploadKind;
use App\Models\CreditCustomer;
use App\Models\LedgerEntry;
use App\Services\Credit\CreditLedger;
use App\Support\CurrentShop;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop();
    app(CurrentShop::class)->set($this->shop);
    $this->ledger = app(CreditLedger::class);
    $this->customer = CreditCustomer::create(['shop_id' => $this->shop->id, 'name' => 'Rahim Office', 'phone' => '01711111111', 'credit_limit' => 50000]);
});

function creditDocOrder($shop, int $pages = 10)
{
    return placeOrder($shop, [['upload_id' => completedUpload($shop, UploadKind::Document, pdfBytes($pages), 'f.pdf', ['page_count' => $pages, 'page_count_verified' => true])->id]]);
}

test('balance after charges and payments, partial payments allowed', function () {
    $a = creditDocOrder($this->shop);
    $b = creditDocOrder($this->shop, 5);
    $this->ledger->chargeOrder($a, $this->customer, $this->owner);
    $this->ledger->chargeOrder($b, $this->customer, $this->owner);
    $owed = $a->fresh()->total + $b->fresh()->total;

    expect($this->customer->fresh()->balance)->toBe($owed);

    $this->ledger->payment($this->customer, 500, 'cash', now(), 'part', $this->owner);
    expect($this->customer->fresh()->balance)->toBe($owed - 500);

    $this->ledger->payment($this->customer->fresh(), $owed - 500, 'bkash', now(), null, $this->owner);
    expect($this->customer->fresh()->balance)->toBe(0)
        ->and($this->ledger->owingSince($this->customer->fresh()))->toBeNull()
        ->and($a->fresh()->payment_status)->toBe(PaymentStatus::Credit);

    $rows = $this->ledger->statement($this->customer->fresh());
    expect($rows)->toHaveCount(4)->and($rows->last()['balance'])->toBe(0);
});

test('"বাকিতে" from the order card adds a new customer on the spot', function () {
    $order = creditDocOrder($this->shop);

    $this->actingAs($this->owner)
        ->post(route('dashboard.orders.credit', $order), ['name' => 'Karim', 'phone' => '+880 1812-345678'])
        ->assertRedirect();

    $customer = CreditCustomer::query()->where('phone', '01812345678')->firstOrFail();
    $order->refresh();

    expect($order->payment_status)->toBe(PaymentStatus::Credit)
        ->and($order->credit_customer_id)->toBe($customer->id)
        ->and($customer->balance)->toBe($order->total);
});

test('going over the credit limit warns but does not block', function () {
    $this->customer->forceFill(['credit_limit' => 100])->save();
    $order = creditDocOrder($this->shop, 20);

    $this->actingAs($this->owner)
        ->post(route('dashboard.orders.credit', $order), ['credit_customer_id' => $this->customer->id])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'warning');

    expect($order->fresh()->payment_status)->toBe(PaymentStatus::Credit);
});

test('price changes follow into the ledger; paying cash or cancelling removes the charge', function () {
    $order = creditDocOrder($this->shop);
    $this->ledger->chargeOrder($order, $this->customer, $this->owner);

    $this->actingAs($this->owner)->put(route('dashboard.orders.price', $order), ['total' => 99])->assertRedirect();
    expect($this->customer->fresh()->balance)->toBe(9900);

    $this->post(route('dashboard.orders.paid', $order))->assertRedirect();
    expect($this->customer->fresh()->balance)->toBe(0)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatus::Paid);

    $other = creditDocOrder($this->shop);
    $this->ledger->chargeOrder($other, $this->customer->fresh(), $this->owner);
    $this->post(route('dashboard.orders.cancel', $other), ['reason' => 'customer left'])->assertRedirect();
    expect($this->customer->fresh()->balance)->toBe(0)->and(LedgerEntry::count())->toBe(0);
});

test('payments, adjustments and the statement PDF over HTTP', function () {
    $order = creditDocOrder($this->shop);
    $this->ledger->chargeOrder($order, $this->customer, $this->owner);
    $total = $order->fresh()->total;

    $this->actingAs($this->owner)
        ->post(route('dashboard.credit.payments', $this->customer), ['amount' => '10.50', 'method' => 'nagad', 'note' => 'first'])
        ->assertRedirect();
    $this->post(route('dashboard.credit.adjustments', $this->customer), ['amount' => -1, 'note' => 'discount'])->assertRedirect();

    expect($this->customer->fresh()->balance)->toBe($total - 1050 - 100);

    $this->get(route('dashboard.credit.show', $this->customer))->assertOk()
        ->assertInertia(fn ($page) => $page->component('dashboard/CreditCustomer')->has('entries', 3));

    $pdf = $this->get(route('dashboard.credit.statement', [$this->customer, now()->format('Y-m')]));
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr($pdf->getContent(), 0, 5))->toBe('%PDF-');

    $this->get(route('dashboard.credit'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('customers.0.id', $this->customer->id)->where('customers.0.owing_since', fn ($v) => $v !== null));
});

test('one shop never sees another shop\'s credit customers', function () {
    [$shopB, $ownerB] = makeShop(['name' => 'B']);
    app(CurrentShop::class)->set($shopB);
    $theirs = CreditCustomer::create(['shop_id' => $shopB->id, 'name' => 'Secret', 'phone' => '01722222222']);
    app(CurrentShop::class)->set($this->shop);

    $this->actingAs($this->owner);
    $this->get(route('dashboard.credit.show', $theirs))->assertNotFound();
    $this->post(route('dashboard.credit.payments', $theirs), ['amount' => 5, 'method' => 'cash'])->assertNotFound();
    $this->getJson(route('dashboard.credit.search', ['q' => 'Secret']))->assertOk()->assertJsonCount(0);
    $this->get(route('dashboard.credit'))->assertInertia(fn ($page) => $page->has('customers', 1));

    $order = creditDocOrder($this->shop);
    $this->post(route('dashboard.orders.credit', $order), ['credit_customer_id' => $theirs->id])->assertSessionHasErrors('credit_customer_id');
    expect($theirs->fresh()->balance)->toBe(0);
});

test('the same phone number can be a credit customer in two shops', function () {
    [$shopB] = makeShop(['name' => 'B']);

    expect(fn () => CreditCustomer::create(['shop_id' => $shopB->id, 'name' => 'Same', 'phone' => '01711111111']))->not->toThrow(Exception::class);
});

test('the credit dialog suggests earlier order customers who are not in the book yet', function () {
    placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'x.pdf', ['page_count' => 1])->id]], ['name' => 'করিম', 'phone' => '01811111111']);

    $this->actingAs($this->owner);
    $this->getJson(route('dashboard.credit.order-customers', ['q' => '01811']))->assertOk()
        ->assertJsonPath('0.name', 'করিম')->assertJsonPath('0.phone', '01811111111');
    $this->getJson(route('dashboard.credit.order-customers', ['q' => 'করিম']))->assertOk()->assertJsonCount(1);

    // Once in the book, the person comes from the credit search instead.
    CreditCustomer::create(['name' => 'করিম', 'phone' => '01811111111']);
    $this->getJson(route('dashboard.credit.order-customers', ['q' => '01811']))->assertOk()->assertJsonCount(0);
});
