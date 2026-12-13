<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UploadKind;
use App\Models\PrintJob;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop();
    $this->order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(5), 'a.pdf', ['page_count' => 5, 'page_count_verified' => true])->id]]);
    $this->item = $this->order->items->first();
    $this->actingAs($this->owner);
});

test('problem message reaches the customer status page', function () {
    $this->post(route('dashboard.orders.problem', $this->order), ['message' => 'ফাইল খুলছে না'])->assertRedirect();

    expect($this->order->fresh()->status)->toBe(OrderStatus::NeedsCustomer);
    $this->getJson(route('customer.order.status', $this->order->public_id))->assertJsonPath('problem_message', 'ফাইল খুলছে না');
});

test('paid, price override and delivered', function () {
    $this->post(route('dashboard.orders.paid', $this->order))->assertRedirect();
    expect($this->order->fresh()->payment_status)->toBe(PaymentStatus::Paid);

    $this->put(route('dashboard.orders.price', $this->order), ['total' => '12.50'])->assertRedirect();
    expect($this->order->fresh()->total)->toBe(1250)->and($this->order->fresh()->total_overridden)->toBeTrue();

    $this->put(route('dashboard.orders.price', $this->order), ['total' => null])->assertRedirect();
    expect($this->order->fresh()->total)->toBe(1500);

    $this->post(route('dashboard.orders.delivered', $this->order))->assertRedirect();
    expect($this->order->fresh()->status)->toBe(OrderStatus::Delivered);
});

test('document options can be edited and are re-priced', function () {
    $this->put(route('dashboard.items.document', $this->item), [
        'copies' => 2, 'color' => true, 'paper' => 'A4', 'duplex' => false, 'page_range' => '1-2', 'orientation' => 'auto',
    ])->assertRedirect();

    $item = $this->item->fresh();
    expect($item->page_range)->toBe('1-2')->and($item->line_total)->toBe(4000); // 2 pages × 2 copies × ৳10
});

test('print all, cancel and reprint', function () {
    $this->post(route('dashboard.orders.print-all', $this->order))->assertRedirect();
    expect(PrintJob::count())->toBe(1);

    $this->post(route('dashboard.orders.cancel', $this->order), ['reason' => 'কাস্টমার আসেননি'])->assertRedirect();
    expect($this->order->fresh()->status)->toBe(OrderStatus::Cancelled)->and(PrintJob::count())->toBe(0);

    $order2 = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'b.pdf', ['page_count' => 1])->id]]);
    $order2->update(['status' => OrderStatus::Delivered]);
    $this->post(route('dashboard.orders.reprint', $order2))->assertRedirect();
    expect($order2->fresh()->status)->toBe(OrderStatus::Printing);
});

test('the history page lists past orders and searches by phone', function () {
    placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'b.pdf', ['page_count' => 1])->id]], ['phone' => '01912345678']);

    $this->get(route('dashboard.history', ['q' => '0191234']))->assertOk()
        ->assertInertia(fn ($page) => $page->component('dashboard/History')->has('orders.data', 1));
});

test('files stream only through the authorised route', function () {
    $response = $this->get(route('dashboard.items.file', [$this->item, 'print']))->assertOk();
    expect($response->headers->get('content-type'))->toBe('application/pdf');

    auth()->logout();
    $this->get(route('dashboard.items.file', [$this->item, 'print']))->assertRedirect(route('login'));
});

test('a cancelled or delivered order can be reopened from past orders and is back on the board', function () {
    $this->post(route('dashboard.orders.cancel', $this->order), ['reason' => 'ভুল ফাইল'])->assertRedirect();

    $this->post(route('dashboard.orders.reopen', $this->order))->assertRedirect();
    $order = $this->order->fresh();
    expect($order->status)->toBe(OrderStatus::Review)
        ->and($order->cancel_reason)->toBeNull()
        ->and($order->status->boardColumn())->toBe('new');

    $this->post(route('dashboard.orders.delivered', $this->order))->assertRedirect();
    $this->post(route('dashboard.orders.reopen', $this->order))->assertRedirect();
    expect($this->order->fresh()->status)->toBe(OrderStatus::Review)
        ->and($this->order->fresh()->delivered_at)->toBeNull();
});

test('an order still on the board cannot be reopened, and other shops cannot reopen it', function () {
    $this->post(route('dashboard.orders.reopen', $this->order))->assertStatus(422);

    $this->order->update(['status' => OrderStatus::Cancelled]);
    [, $stranger] = makeShop();
    $this->actingAs($stranger)->post(route('dashboard.orders.reopen', $this->order))->assertNotFound();
    expect($this->order->fresh()->status)->toBe(OrderStatus::Cancelled);
});
