<?php

use App\Models\PriceRule;
use App\Models\Shop;
use App\Models\User;

beforeEach(function () {
    fakeStorage();
});

test('a new owner creates a shop with starter prices and presets', function () {
    seedCatalog();
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('onboarding.shop.store'), ['name' => 'Rahim Computer', 'slug' => 'rahim-computer'])
        ->assertRedirect(route('dashboard'));

    $shop = Shop::where('slug', 'rahim-computer')->first();
    expect($shop->owner_id)->toBe($user->id)
        ->and($user->isOwnerOf($shop))->toBeTrue()
        ->and($shop->default_photo_preset_id)->toBe(passport()->id)
        ->and(PriceRule::withoutGlobalScopes()->where('shop_id', $shop->id)->count())->toBeGreaterThan(3)
        ->and(strlen($shop->referral_code))->toBe(8);
});

test('reserved or taken slugs are refused', function () {
    [$shop] = makeShop();
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('onboarding.shop.store'), ['name' => 'X', 'slug' => 'admin'])->assertSessionHasErrors('slug');
    $this->actingAs($user)->post(route('onboarding.shop.store'), ['name' => 'X', 'slug' => $shop->slug])->assertSessionHasErrors('slug');
});

test('the owner saves prices, presets and defaults', function () {
    [$shop, $owner] = makeShop();

    $this->actingAs($owner)->put(route('shop.pricing.update'), [
        'rules' => [
            ['service' => 'bw_page', 'paper' => null, 'duplex' => false, 'min_qty' => 1, 'price' => '2'],
            ['service' => 'bw_page', 'paper' => null, 'duplex' => false, 'min_qty' => 50, 'price' => '1.5'],
        ],
        'presets' => [['id' => passport()->id, 'enabled' => true, 'price_override' => '50']],
        'defaults' => [
            'default_photo_preset_id' => passport()->id, 'default_photo_copies' => 4, 'default_photo_paper' => '4R',
            'default_photo_background' => '#ffffff', 'default_doc_copies' => 1, 'default_doc_color' => false, 'default_doc_paper' => 'A4',
        ],
        'settings' => [
            'accept_photos' => true, 'accept_documents' => true, 'phone_required' => true, 'auto_print_documents' => true,
            'auto_print_max_pages' => 10, 'auto_print_color' => false, 'photo_pricing_mode' => 'per_copy', 'upload_original_photo' => false,
            'min_order_total' => '5',
        ],
    ])->assertRedirect();

    $shop->refresh();
    expect(PriceRule::withoutGlobalScopes()->where('shop_id', $shop->id)->pluck('unit_price')->sort()->values()->all())->toBe([150, 200])
        ->and($shop->photoPresets()->count())->toBe(1)
        ->and($shop->photoPresets()->first()->pivot->price_override)->toBe(5000)
        ->and($shop->setting('phone_required'))->toBeTrue()
        ->and($shop->setting('min_order_total'))->toBe(500);
});

test('profile and open/closed toggle', function () {
    [$shop, $owner] = makeShop();

    $this->actingAs($owner)->post(route('shop.profile.update'), [
        'name' => 'নতুন নাম', 'slug' => 'notun-nam', 'is_open' => true, 'opening_hours' => 'সকাল ৯টা – রাত ১০টা',
    ])->assertRedirect();
    expect($shop->fresh()->slug)->toBe('notun-nam')->and($shop->fresh()->opening_hours)->toBe(['text' => 'সকাল ৯টা – রাত ১০টা']);

    $this->actingAs($owner)->post(route('shop.toggle-open'))->assertRedirect();
    expect($shop->fresh()->is_open)->toBeFalse();
});

test('QR poster PDFs are generated with the Bangla font', function (string $size) {
    [$shop, $owner] = makeShop();

    $response = $this->actingAs($owner)->get(route('shop.poster.pdf', $size))->assertOk();
    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF')
        ->and($response->getContent())->toContain('HindSiliguri');
})->with(['A4', 'A5']);
