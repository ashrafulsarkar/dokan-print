<?php

use App\Enums\UploadKind;
use App\Models\Counter;
use App\Models\Order;
use App\Services\Printing\PrintService;

/*
| Several counters in one shop (Phase 5, plan feature `branches`).
*/

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop(['name' => 'Rahim Print']);
    $this->shop = putOnPlan($this->shop, 'business');
    $this->photo = Counter::withoutGlobalScopes()->create(['shop_id' => $this->shop->id, 'name' => 'Photo', 'sort_order' => 1]);
    $this->docs = Counter::withoutGlobalScopes()->create(['shop_id' => $this->shop->id, 'name' => 'Docs', 'sort_order' => 2]);
});

function counterOrder($test, ?int $counterId): Order
{
    $upload = completedUpload($test->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1, 'page_count_verified' => true]);
    $res = $test->postJson(route('customer.orders.store', $test->shop->slug), ['items' => [['upload_id' => $upload->id]], 'counter_id' => $counterId])->assertOk();

    return Order::withoutGlobalScopes()->where('public_id', $res->json('public_id'))->sole();
}

test('the counter QR link preselects the counter on the customer page', function () {
    $this->get(route('customer.shop', $this->shop).'?counter='.$this->docs->id)
        ->assertInertia(fn ($page) => $page->has('counters', 2)->where('counterId', $this->docs->id));

    // A counter of another shop is ignored.
    [$other] = makeShop();
    $foreign = Counter::withoutGlobalScopes()->create(['shop_id' => $other->id, 'name' => 'X']);
    $this->get(route('customer.shop', $this->shop).'?counter='.$foreign->id)
        ->assertInertia(fn ($page) => $page->where('counterId', null));

    expect(counterOrder($this, $foreign->id)->counter_id)->toBeNull()
        ->and(counterOrder($this, $this->photo->id)->counter_id)->toBe($this->photo->id);
});

test('with one active counter or without the feature, a shop works as before', function () {
    $this->docs->update(['is_active' => false]);
    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page->has('counters', 0));
    expect(counterOrder($this, $this->photo->id)->counter_id)->toBeNull();

    $this->docs->update(['is_active' => true]);
    setPlanFeature('business', 'branches', 'false');
    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page->has('counters', 0));
});

test('each counter prints on its own computer; a shared computer takes any job', function () {
    [$photoPc] = pairDevice($this->shop, 'Photo PC');
    [$docsPc] = pairDevice($this->shop, 'Docs PC');
    [$sharedPc] = pairDevice($this->shop, 'Back office');
    $photoPc->update(['counter_id' => $this->photo->id]);
    $docsPc->update(['counter_id' => $this->docs->id]);

    $forDocs = counterOrder($this, $this->docs->id);
    $forPhoto = counterOrder($this, $this->photo->id);
    $service = app(PrintService::class);
    $service->printAll($forDocs->fresh('items'), $this->owner);
    $service->printAll($forPhoto->fresh('items'), $this->owner);

    // The photo computer skips the older docs job and takes its own.
    $job = $service->claimNext($photoPc->fresh());
    expect($job->item->order_id)->toBe($forPhoto->id)
        ->and($service->claimNext($photoPc->fresh()))->toBeNull();

    // The shared computer can take the docs job when the docs computer is busy.
    expect($service->claimNext($sharedPc->fresh())->item->order_id)->toBe($forDocs->id)
        ->and($service->claimNext($docsPc->fresh()))->toBeNull();
});

test('an order without a counter goes to any computer', function () {
    [$photoPc] = pairDevice($this->shop, 'Photo PC');
    $photoPc->update(['counter_id' => $this->photo->id]);
    $order = counterOrder($this, null);
    app(PrintService::class)->printAll($order->fresh('items'), $this->owner);

    expect(app(PrintService::class)->claimNext($photoPc->fresh())->item->order_id)->toBe($order->id);
});

test('staff move an order to another counter from the board', function () {
    $order = counterOrder($this, $this->photo->id);

    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->has('counters', 2)->where('orders.0.counter.name', 'Photo'));

    $this->actingAs($this->owner)->put(route('dashboard.orders.counter', $order), ['counter_id' => $this->docs->id])->assertRedirect();
    expect($order->fresh()->counter_id)->toBe($this->docs->id);

    $this->actingAs($this->owner)->put(route('dashboard.orders.counter', $order), ['counter_id' => null]);
    expect($order->fresh()->counter_id)->toBeNull();
});

test('the owner manages counters and assigns computers', function () {
    $this->actingAs($this->owner)->post(route('shop.counters.store'), ['name' => 'Express'])->assertRedirect();
    $express = Counter::withoutGlobalScopes()->where('name', 'Express')->sole();

    $this->actingAs($this->owner)->get(route('shop.counters'))
        ->assertInertia(fn ($page) => $page->component('shop/Counters')->has('counters', 3)
            ->where('counters.2.url', route('customer.shop', $this->shop).'?counter='.$express->id));

    [$pc] = pairDevice($this->shop);
    $this->actingAs($this->owner)->put(route('shop.devices.update', $pc), [
        'name' => 'PC', 'accepts' => ['document'], 'counter_id' => $express->id,
    ])->assertSessionHasNoErrors();
    expect($pc->fresh()->counter_id)->toBe($express->id);

    // Deleting the counter frees its computer and orders.
    $order = counterOrder($this, $express->id);
    $this->actingAs($this->owner)->delete(route('shop.counters.destroy', $express))->assertRedirect();
    expect($pc->fresh()->counter_id)->toBeNull()->and($order->fresh()->counter_id)->toBeNull();
});

test('a computer cannot be put on another shop\'s counter, and staff cannot manage counters', function () {
    [$other] = makeShop();
    $foreign = Counter::withoutGlobalScopes()->create(['shop_id' => $other->id, 'name' => 'X']);
    [$pc] = pairDevice($this->shop);

    $this->actingAs($this->owner)->put(route('shop.devices.update', $pc), ['name' => 'PC', 'accepts' => ['document'], 'counter_id' => $foreign->id])
        ->assertSessionHasErrors('counter_id');

    $staff = makeStaff($this->shop);
    $this->actingAs($staff)->get(route('shop.counters'))->assertForbidden();
});
