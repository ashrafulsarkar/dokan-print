<?php

use App\Enums\UploadKind;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Printing\PrintService;
use App\Support\CurrentShop;

beforeEach(function () {
    fakeStorage();
    [$this->shopA, $this->ownerA] = makeShop(['name' => 'Shop A']);
    [$this->shopB, $this->ownerB] = makeShop(['name' => 'Shop B']);

    $this->orderB = placeOrder($this->shopB, [['upload_id' => completedUpload($this->shopB, UploadKind::Document, pdfBytes(1), 'secret.pdf', ['page_count' => 1])->id]], ['phone' => '01799999999']);
    $this->itemB = $this->orderB->items->first();
});

test('one shop never sees another shop\'s orders on the board', function () {
    placeOrder($this->shopA, [['upload_id' => completedUpload($this->shopA, UploadKind::Document, pdfBytes(1), 'mine.pdf', ['page_count' => 1])->id]]);

    $this->actingAs($this->ownerA)->get(route('dashboard'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('orders', 1)->where('orders.0.items.0.original_name', 'mine.pdf'));
});

test('another shop\'s items and files cannot be opened or changed', function () {
    $this->actingAs($this->ownerA);

    $this->get(route('dashboard.items.file', [$this->itemB, 'print']))->assertNotFound();
    $this->post(route('dashboard.items.print', $this->itemB))->assertNotFound();
    $this->put(route('dashboard.items.document', $this->itemB), ['copies' => 9, 'color' => true, 'paper' => 'A4', 'duplex' => false, 'orientation' => 'auto'])->assertNotFound();
    $this->post(route('dashboard.orders.problem', $this->orderB), ['message' => 'x'])->assertNotFound();
    $this->post(route('dashboard.orders.delivered', $this->orderB))->assertNotFound();
    $this->put(route('dashboard.orders.price', $this->orderB), ['total' => 0])->assertNotFound();

    expect($this->itemB->fresh()->copies)->toBe(1)->and($this->orderB->fresh()->status->value)->toBe('review');
});

test('staff of one shop cannot switch into another shop', function () {
    $this->actingAs($this->ownerA)->post(route('shops.switch', $this->shopB->id))->assertForbidden();
});

test('the global scope hides other shops\' rows when a shop is active', function () {
    app(CurrentShop::class)->set($this->shopA);

    expect(Order::find($this->orderB->id))->toBeNull()
        ->and(OrderItem::find($this->itemB->id))->toBeNull()
        ->and(Order::count())->toBe(0);
});

test('a device of one shop never receives another shop\'s jobs', function () {
    [, $tokenA] = pairDevice($this->shopA);
    app(PrintService::class)->queue($this->itemB, $this->ownerB);

    $this->withToken($tokenA)->getJson('/api/agent/jobs/next')->assertNoContent();
});

test('a device cannot read another shop\'s job file by id', function () {
    [, $tokenA] = pairDevice($this->shopA);
    [, $tokenB] = pairDevice($this->shopB);
    app(PrintService::class)->queue($this->itemB, $this->ownerB);
    $job = $this->withToken($tokenB)->getJson('/api/agent/jobs/next')->json();

    $this->withToken($tokenA)->get("/api/agent/jobs/{$job['id']}/file")->assertNotFound();
});

test('staff can work orders but cannot change prices or devices', function () {
    $staff = User::factory()->create();
    $this->shopA->users()->attach($staff->id, ['role' => 'staff']);
    $orderA = placeOrder($this->shopA, [['upload_id' => completedUpload($this->shopA, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1])->id]]);

    $this->actingAs($staff);
    $this->post(route('dashboard.orders.paid', $orderA))->assertRedirect();
    $this->get(route('shop.pricing'))->assertForbidden();
    $this->get(route('shop.devices'))->assertForbidden();
    $this->post(route('shop.devices.store'), ['name' => 'x'])->assertForbidden();
});
