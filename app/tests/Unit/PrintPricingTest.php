<?php

use App\Enums\UploadKind;
use App\Models\PriceRule;
use App\Services\Printing\PrintPricing;

beforeEach(function () {
    fakeStorage();
    [$this->shop] = makeShop();
});

test('documents cost pages × copies × per-page rate', function () {
    $order = placeOrder($this->shop, [[
        'upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(3), 'a.pdf', ['page_count' => 3, 'page_count_verified' => true])->id,
        'copies' => 2,
    ]]);

    // Starter price: B/W ৳3 per page.
    expect($order->items->first()->line_total)->toBe(1800)->and($order->total)->toBe(1800);
});

test('quantity tiers lower the per-page rate above the threshold', function () {
    $order = placeOrder($this->shop, [[
        'upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 60, 'page_count_verified' => true])->id,
    ]]);

    // 60 pages ≥ 50 → ৳2 per page.
    expect($order->items->first()->unit_price)->toBe(200)->and($order->total)->toBe(12000);
});

test('colour, page range and duplex change the price', function () {
    $order = placeOrder($this->shop, [[
        'upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 10, 'page_count_verified' => true])->id,
        'color' => true,
    ]]);
    $item = $order->items->first();
    expect($item->line_total)->toBe(10000); // 10 × ৳10

    $item->update(['page_range' => '1-3,5', 'color' => false, 'duplex' => true]);
    $price = app(PrintPricing::class)->priceItem($item->fresh());
    expect($price['unit_price'])->toBe(250)->and($price['line_total'])->toBe(1000); // 4 pages duplex ৳2.50
});

test('duplex falls back to the single-sided rate when no duplex rule exists', function () {
    PriceRule::where('duplex', true)->delete();
    $order = placeOrder($this->shop, [[
        'upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 2, 'page_count_verified' => true])->id,
    ]]);
    $item = $order->items->first();
    $item->update(['duplex' => true]);

    expect(app(PrintPricing::class)->priceItem($item->fresh())['unit_price'])->toBe(300);
});

test('paper-specific rules win over any-paper rules', function () {
    PriceRule::create(['shop_id' => $this->shop->id, 'service' => 'bw_page', 'paper' => 'Legal', 'duplex' => false, 'min_qty' => 1, 'unit_price' => 500]);
    $order = placeOrder($this->shop, [[
        'upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1, 'page_count_verified' => true])->id,
    ]]);
    $item = $order->items->first();
    $item->update(['paper' => 'Legal']);

    expect(app(PrintPricing::class)->priceItem($item->fresh())['unit_price'])->toBe(500);
});

test('photos are charged per sheet or per copy, with preset override', function () {
    $order = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id, 'copies' => 12]]);
    $item = $order->items->first();

    // 2 sheets either way (6 portrait or 8 landscape a sheet), so portrait.
    expect($item->paper_layout['sheets'])->toBe(2)
        ->and($item->line_total)->toBe(8000); // 2 sheets × ৳40

    $this->shop->forceFill(['settings' => array_merge($this->shop->settings, ['photo_pricing_mode' => 'per_copy'])])->save();
    $this->shop->photoPresets()->updateExistingPivot(passport()->id, ['price_override' => 1000]);

    expect(app(PrintPricing::class)->priceItem($item->fresh(), $this->shop->fresh())['line_total'])->toBe(12000); // 12 × ৳10
});

test('unknown page counts give an unknown price, not zero-priced certainty', function () {
    $order = placeOrder($this->shop, [[
        'upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => null])->id,
    ]]);

    expect(app(PrintPricing::class)->isKnown($order))->toBeFalse();
});
