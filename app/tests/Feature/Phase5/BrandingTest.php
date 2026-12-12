<?php

use App\Enums\UploadKind;
use App\Support\Branding;
use Illuminate\Http\UploadedFile;

/*
| Shop branding without a custom domain (Phase 5): logo and colour on the customer pages
| and the poster; "Runs on DokanPrint" only for shops without the feature.
*/

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop(['name' => 'Rahim Print']);
});

test('without the feature the customer page uses the default look and shows "runs on"', function () {
    $this->shop = putOnPlan($this->shop, 'pro');
    $this->shop->forceFill(['brand_color' => '#7c2d12'])->save(); // kept from an earlier plan

    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page
        ->where('shop.brand.color', Branding::DEFAULT_COLOR)
        ->where('shop.brand.logo_url', null)
        ->where('shop.brand.powered_by', true));
});

test('with the feature the owner sets a colour and the customer pages use it', function () {
    $this->shop = putOnPlan($this->shop, 'business');

    $this->actingAs($this->owner)->post(route('shop.profile.update'), [
        'name' => 'Rahim Print', 'slug' => $this->shop->slug, 'is_open' => true,
        'brand_color' => '#7C2D12',
        'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
    ])->assertSessionHasNoErrors();

    expect($this->shop->fresh()->brand_color)->toBe('#7c2d12');
    auth()->logout();

    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page
        ->where('shop.brand.color', '#7c2d12')
        ->where('shop.brand.light', Branding::mix('#7c2d12', 0.9))
        ->where('shop.brand.logo_url', route('shop.logo', $this->shop))
        ->where('shop.brand.powered_by', false));

    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1])->id]]);
    $this->get(route('customer.order', $order->public_id))->assertInertia(fn ($page) => $page->where('shop.brand.color', '#7c2d12'));
});

test('a colour too light for white text is refused', function () {
    $this->shop = putOnPlan($this->shop, 'business');

    $this->actingAs($this->owner)->post(route('shop.profile.update'), [
        'name' => 'Rahim Print', 'slug' => $this->shop->slug, 'is_open' => true, 'brand_color' => '#fde047',
    ])->assertSessionHasErrors('brand_color');

    $this->actingAs($this->owner)->post(route('shop.profile.update'), [
        'name' => 'Rahim Print', 'slug' => $this->shop->slug, 'is_open' => true, 'brand_color' => 'red',
    ])->assertSessionHasErrors('brand_color');
});

test('a plan without branding cannot set a colour', function () {
    $this->shop = putOnPlan($this->shop, 'pro');

    $this->actingAs($this->owner)->post(route('shop.profile.update'), [
        'name' => 'Rahim Print', 'slug' => $this->shop->slug, 'is_open' => true, 'brand_color' => '#7c2d12',
    ])->assertSessionHasNoErrors();

    expect($this->shop->fresh()->brand_color)->toBeNull();
});

test('the poster PDF still renders with a logo and colour', function () {
    $this->shop = putOnPlan($this->shop, 'business');
    $this->actingAs($this->owner)->post(route('shop.profile.update'), [
        'name' => 'Rahim Print', 'slug' => $this->shop->slug, 'is_open' => true, 'brand_color' => '#7c2d12',
        'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
    ]);

    $pdf = $this->actingAs($this->owner)->get(route('shop.poster.pdf', 'A4'))->assertOk()->getContent();
    expect(substr($pdf, 0, 4))->toBe('%PDF');
});

test('readable colours are dark enough for white text', function () {
    expect(Branding::readable('#0f766e'))->toBeTrue()
        ->and(Branding::readable('#1d4ed8'))->toBeTrue()
        ->and(Branding::readable('#ffffff'))->toBeFalse()
        ->and(Branding::readable('#fde047'))->toBeFalse()
        ->and(Branding::mix('#000000', 0.5))->toBe('#808080');
});
