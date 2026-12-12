<?php

use App\Enums\OrderStatus;
use App\Enums\UploadKind;
use App\Models\Order;
use App\Models\PhotoPreset;
use App\Models\PrintJob;
use App\Models\SavedPhoto;
use App\Services\Files\FileStore;
use App\Services\Maintenance\FilePruner;
use App\Support\CurrentShop;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop();
    $this->files = app(FileStore::class);
});

function savedPhotoOrder($shop, array $extra = []): Order
{
    return placeOrder($shop, [['upload_id' => processedPhotoUpload($shop)->id]], $extra);
}

test('nothing is kept without the customer\'s tick', function () {
    $order = savedPhotoOrder($this->shop, ['phone' => '01711111111']);
    printEverything($order, $this->owner);

    expect($order->fresh()->status)->toBe(OrderStatus::Ready)
        ->and(SavedPhoto::withoutGlobalScopes()->count())->toBe(0);
});

test('a ticked order keeps only the final photo once printed, for the shop\'s days', function () {
    $this->shop->forceFill(['saved_photo_days' => 10])->save();
    $order = savedPhotoOrder($this->shop, ['phone' => '01711111111', 'keep_photos' => true]);

    expect(SavedPhoto::withoutGlobalScopes()->count())->toBe(0); // not before review & print

    printEverything($order, $this->owner);
    $saved = SavedPhoto::withoutGlobalScopes()->sole();
    $item = $order->items->first();

    expect($saved->phone)->toBe('01711111111')
        ->and($saved->shop_id)->toBe($this->shop->id)
        ->and($saved->expires_at->diffInDays($order->created_at, true))->toEqualWithDelta(10, 0.01)
        ->and($this->files->sha256($saved->final_image_path))->toBe($this->files->sha256($item->final_image_path))
        ->and($saved->final_image_path)->toStartWith("shops/{$this->shop->id}/saved/");

    // Order files are pruned after 24 h; the kept photo stays until it expires.
    $this->travel(2)->days();
    app(FilePruner::class)->run();
    expect($this->files->exists($saved->fresh()->final_image_path))->toBeTrue();

    $this->travel(9)->days();
    app(FilePruner::class)->run();
    expect($saved->fresh()->deleted_at)->not->toBeNull()
        ->and($saved->fresh()->final_image_path)->toBeNull();
});

test('the customer can delete their kept photos at once from the status page', function () {
    $order = savedPhotoOrder($this->shop, ['phone' => '01711111111', 'keep_photos' => true]);
    printEverything($order, $this->owner);
    $path = SavedPhoto::withoutGlobalScopes()->sole()->final_image_path;

    $this->postJson(route('customer.order.forget-photos', $order->public_id))->assertOk()->assertJsonPath('kept_photos', null);

    expect($this->files->exists($path))->toBeFalse()
        ->and(SavedPhoto::withoutGlobalScopes()->sole()->deleted_at)->not->toBeNull()
        ->and($order->fresh()->keep_photos)->toBeFalse();

    // A reprint of the old order must not bring them back.
    $this->actingAs($this->owner)->post(route('dashboard.orders.delivered', $order));
    expect(SavedPhoto::withoutGlobalScopes()->whereNull('deleted_at')->count())->toBe(0);
});

test('the shop finds saved photos by mobile number and reprints straight to the printer', function () {
    $order = savedPhotoOrder($this->shop, ['phone' => '01711111111', 'keep_photos' => true, 'name' => 'Rina']);
    printEverything($order, $this->owner);
    $saved = SavedPhoto::withoutGlobalScopes()->sole();

    $this->actingAs($this->owner)
        ->get(route('dashboard.saved-photos', ['phone' => '০১৭১১১১১১১১']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('dashboard/SavedPhotos', false)->has('photos', 1)->where('photos.0.id', $saved->id));

    $this->post(route('dashboard.saved-photos.reprint'), ['photos' => [['id' => $saved->id, 'copies' => 8]]])->assertRedirect(route('dashboard'));

    $new = Order::withoutGlobalScopes()->latest('id')->first();
    $item = $new->items->sole();

    expect($new->id)->not->toBe($order->id)
        ->and($new->customer_name)->toBe('Rina')
        ->and($item->copies)->toBe(8)
        ->and($item->saved_photo_id)->toBe($saved->id)
        ->and($item->print_path)->not->toBeNull()
        ->and($new->status)->toBe(OrderStatus::Printing)
        ->and(PrintJob::withoutGlobalScopes()->where('order_item_id', $item->id)->count())->toBe(1);

    // A different size needs a new photo: there is no source left to re-crop.
    $stamp = PhotoPreset::query()->where('slug', 'stamp')->first();
    $this->put(route('dashboard.items.photo-options', $item), ['preset_id' => $stamp->id, 'copies' => 4, 'paper' => '4R'])
        ->assertSessionHasErrors('preset_id');
});

test('a customer reprint waits for the shop\'s review', function () {
    $order = savedPhotoOrder($this->shop, ['phone' => '01711111111', 'keep_photos' => true]);
    printEverything($order, $this->owner);

    $this->getJson(route('customer.order.status', $order->public_id))->assertJsonPath('kept_photos.count', 1);

    $response = $this->postJson(route('customer.order.reprint', $order->public_id), ['copies' => 4])->assertOk();
    $new = Order::withoutGlobalScopes()->where('public_id', $response->json('public_id'))->sole();

    expect($new->status)->toBe(OrderStatus::Review)
        ->and(PrintJob::withoutGlobalScopes()->where('order_item_id', $new->items->first()->id)->count())->toBe(0);
});

test('saved photos are only visible in their own shop', function () {
    $order = savedPhotoOrder($this->shop, ['phone' => '01711111111', 'keep_photos' => true]);
    printEverything($order, $this->owner);
    $saved = SavedPhoto::withoutGlobalScopes()->sole();

    [$shopB, $ownerB] = makeShop(['name' => 'B']);
    app(CurrentShop::class)->set(null);

    $this->actingAs($ownerB)->get(route('dashboard.saved-photos', ['phone' => '01711111111']))
        ->assertInertia(fn ($page) => $page->has('photos', 0));
    $this->get(route('dashboard.saved-photos.image', $saved))->assertNotFound();
    $this->post(route('dashboard.saved-photos.reprint'), ['photos' => [['id' => $saved->id, 'copies' => 1]]])->assertNotFound();
    $this->delete(route('dashboard.saved-photos.destroy', $saved))->assertNotFound();
});

test('documents are never kept, even with the tick', function () {
    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'nid.pdf', ['page_count' => 1])->id]], ['phone' => '01711111111', 'keep_photos' => true]);
    printEverything($order, $this->owner);

    expect(SavedPhoto::withoutGlobalScopes()->count())->toBe(0);
});

test('the shop can keep the photos when the customer asks at the counter', function () {
    $this->shop->forceFill(['saved_photo_days' => 10])->save();
    // No tick and no phone on the customer's side.
    $order = savedPhotoOrder($this->shop);
    $this->actingAs($this->owner);

    $this->post(route('dashboard.orders.keep-photos', $order), ['phone' => '০১৭১১১১১১১১'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $order->refresh();
    $saved = SavedPhoto::withoutGlobalScopes()->sole();
    expect($order->keep_photos)->toBeTrue()
        ->and($order->customer_phone)->toBe('01711111111')
        ->and($saved->phone)->toBe('01711111111')
        ->and($saved->expires_at->diffInDays($order->created_at, true))->toEqualWithDelta(10, 0.01);

    // The shop finds it under "রাখা ছবি".
    $this->get(route('dashboard.saved-photos', ['phone' => '01711111111']))->assertOk()
        ->assertInertia(fn ($p) => $p->has('photos', 1));
});

test('keeping photos needs a valid mobile and an order within the saved days', function () {
    $order = savedPhotoOrder($this->shop);
    $this->actingAs($this->owner);

    $this->post(route('dashboard.orders.keep-photos', $order), ['phone' => '123'])->assertSessionHasErrors('phone');

    $this->shop->forceFill(['saved_photo_days' => 7])->save();
    $order->forceFill(['created_at' => now()->subDays(8)])->save();
    $this->post(route('dashboard.orders.keep-photos', $order), ['phone' => '01711111111'])->assertRedirect();
    expect($order->fresh()->keep_photos)->toBeFalse()
        ->and(SavedPhoto::withoutGlobalScopes()->count())->toBe(0);
});
