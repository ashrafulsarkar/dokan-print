<?php

use App\Enums\ItemType;
use App\Enums\OrderStatus;
use App\Enums\UploadKind;
use App\Models\OrderItem;
use App\Models\ShopService;
use App\Support\CurrentShop;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop();
    app(CurrentShop::class)->set($this->shop);
    $this->lamination = ShopService::create(['shop_id' => $this->shop->id, 'name' => 'Lamination', 'price' => 2000, 'requires_file' => false, 'is_active' => true]);
    $this->form = ShopService::create(['shop_id' => $this->shop->id, 'name' => 'Online form', 'price' => null, 'requires_file' => true, 'is_active' => true]);
    app(CurrentShop::class)->set(null);
});

test('the owner manages the service list; staff cannot', function () {
    $this->actingAs($this->owner)
        ->post(route('shop.services.store'), ['name' => 'Spiral binding', 'price' => 40, 'requires_file' => false, 'is_active' => true])
        ->assertRedirect();
    expect(ShopService::withoutGlobalScopes()->where('name', 'Spiral binding')->value('price'))->toBe(4000);

    $staff = makeStaff($this->shop);
    $this->actingAs($staff)->get(route('shop.services'))->assertForbidden();
    $this->actingAs($staff)->post(route('shop.services.store'), ['name' => 'x', 'requires_file' => false, 'is_active' => true])->assertForbidden();
});

test('a service goes on the work list, priced, and does not print', function () {
    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(2), 'f.pdf', ['page_count' => 2, 'page_count_verified' => true])->id]]);
    $before = $order->total;

    $this->actingAs($this->owner)->post(route('dashboard.orders.services', $order), ['shop_service_id' => $this->lamination->id, 'quantity' => 2])->assertRedirect();
    $this->post(route('dashboard.orders.services', $order), ['shop_service_id' => $this->form->id, 'price' => 150, 'note' => 'BCS form'])->assertRedirect();

    $items = OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->where('type', ItemType::ManualService)->get();
    expect($items)->toHaveCount(2)
        ->and($order->fresh()->total)->toBe($before + 4000 + 15000)
        ->and($items->firstWhere('note', 'BCS form')->unit_price)->toBe(15000);

    // Printing the document is not enough: the order is ready when the work list is done too.
    printEverything($order, $this->owner);
    expect($order->fresh()->status)->toBe(OrderStatus::Review);

    foreach ($items as $item) {
        $this->post(route('dashboard.items.done', $item), ['done' => true])->assertRedirect();
    }
    expect($order->fresh()->status)->toBe(OrderStatus::Ready);
});

test('an order with only services is ready when they are done; editing and removing reprices', function () {
    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'f.pdf', ['page_count' => 1, 'page_count_verified' => true])->id]]);
    $this->actingAs($this->owner)->post(route('dashboard.orders.services', $order), ['shop_service_id' => $this->lamination->id]);
    $service = OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->where('type', ItemType::ManualService)->sole();

    $this->put(route('dashboard.items.service', $service), ['quantity' => 3, 'price' => 25, 'note' => null])->assertRedirect();
    expect($service->fresh()->line_total)->toBe(7500);

    $this->delete(route('dashboard.items.service.destroy', $service))->assertRedirect();
    expect(OrderItem::withoutGlobalScopes()->find($service->id))->toBeNull();
});

test('another shop\'s services cannot be added to an order', function () {
    [$shopB, $ownerB] = makeShop(['name' => 'B']);
    $order = placeOrder($shopB, [['upload_id' => completedUpload($shopB, UploadKind::Document, pdfBytes(1), 'f.pdf', ['page_count' => 1])->id]]);

    $this->actingAs($ownerB)->post(route('dashboard.orders.services', $order), ['shop_service_id' => $this->lamination->id])
        ->assertSessionHasErrors('shop_service_id');
});
