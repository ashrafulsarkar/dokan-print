<?php

use App\Models\Shop;
use App\Services\Directory\ShopDirectory;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    fakeStorage();
    Notification::fake();
});

/** A listed shop at a point in Brahmanbaria (Sadar is about 23.96, 91.11). */
function listedShop(string $name, array $attrs = []): Shop
{
    [$shop] = makeShop(['name' => $name]);
    $shop->forceFill(array_merge([
        'is_listed' => true,
        'district' => 'Brahmanbaria',
        'upazila' => 'Sadar',
        'latitude' => 23.9571,
        'longitude' => 91.1115,
    ], $attrs))->save();

    return $shop->fresh();
}

test('districts are stored by slug and upazilas get a URL slug', function () {
    $shop = listedShop('A', ['district' => 'ব্রাহ্মণবাড়িয়া', 'upazila' => 'Kasba']);

    expect($shop->district)->toBe('brahmanbaria')->and($shop->upazila_slug)->toBe('kasba');
});

test('shops that did not turn the directory on are never listed', function () {
    $listed = listedShop('Listed Shop');
    $hidden = listedShop('Hidden Shop', ['is_listed' => false]);
    $suspended = listedShop('Suspended Shop', ['suspended_at' => now()]);

    $slugs = app(ShopDirectory::class)->search(['district' => 'brahmanbaria'])->pluck('slug');
    expect($slugs->all())->toBe([$listed->slug]);

    $this->get(route('directory.district', 'brahmanbaria'))->assertOk()
        ->assertSee('Listed Shop')->assertDontSee('Hidden Shop')->assertDontSee('Suspended Shop');
    $this->get(route('directory.shop', $hidden->slug))->assertNotFound();
    $this->get(route('directory.shop', $suspended->slug))->assertNotFound();
    $this->get(route('sitemap'))->assertOk()->assertSee(route('directory.shop', $listed->slug))
        ->assertDontSee(route('directory.shop', $hidden->slug));
});

test('expired shops drop out of the directory', function () {
    $shop = listedShop('Old Shop');
    $this->travel(60)->days();

    expect(app(ShopDirectory::class)->search(['district' => 'brahmanbaria']))->toBeEmpty();
    $this->get(route('directory.shop', $shop->slug))->assertNotFound();
});

test('near me sorts by distance and leaves out far shops', function () {
    $far = listedShop('Far', ['latitude' => 23.8103, 'longitude' => 90.4125]);   // Dhaka, ~70 km
    $mid = listedShop('Mid', ['latitude' => 23.9900, 'longitude' => 91.1500]);   // ~5 km
    $near = listedShop('Near', ['latitude' => 23.9580, 'longitude' => 91.1120]); // ~0.1 km
    listedShop('No point', ['latitude' => null, 'longitude' => null]);

    $rows = app(ShopDirectory::class)->search(['lat' => 23.9571, 'lng' => 91.1115]);

    expect($rows->pluck('slug')->all())->toBe([$near->slug, $mid->slug])
        ->and($rows[0]['distance_km'])->toBeLessThan(0.5)
        ->and($rows[1]['distance_km'])->toBeGreaterThan(4)->toBeLessThan(6);

    $this->get(route('directory.index', ['lat' => 23.9571, 'lng' => 91.1115]))->assertOk()
        ->assertSeeInOrder(['Near', 'Mid'])->assertDontSee('>Far<', false)
        ->assertSee('noindex', false);
});

test('area and shop pages are readable without JavaScript, with LocalBusiness markup', function () {
    $shop = listedShop('Rahim Print', ['address' => 'Court Road', 'phone' => '01711111111']);

    $this->get(route('directory.upazila', ['brahmanbaria', 'sadar']))->assertOk()
        ->assertSee('"@type":"LocalBusiness"', false)->assertSee('Rahim Print')
        ->assertSee($shop->uploadUrl());
    $this->get(route('directory.upazila', ['brahmanbaria', 'nowhere']))->assertNotFound();
    $this->get(route('directory.district', 'atlantis'))->assertNotFound();

    $this->get(route('directory.shop', $shop->slug))->assertOk()
        ->assertSee('"telephone":"01711111111"', false)
        ->assertSee('google.com/maps/dir', false);
});

test('featured (Business) shops come first in an area', function () {
    listedShop('Aaa Basic');
    $business = listedShop('Zzz Business');
    putOnPlan($business, 'business');

    $rows = app(ShopDirectory::class)->search(['district' => 'brahmanbaria']);
    expect($rows->first()['slug'])->toBe($business->slug)->and($rows->first()['featured'])->toBeTrue();
});

test('directory pages are Vue pages, so moving between them needs no reload', function () {
    $shop = listedShop('Rahim Print');

    $this->get(route('directory.index'))->assertInertia(fn ($p) => $p->component('site/Shops')
        ->where('shops', null)->has('districts', 64)->where('areas.0.upazilas.0.slug', 'sadar')->has('site.nav'));
    $this->get(route('directory.index', ['district' => 'brahmanbaria', 'upazila' => 'sadar']))
        ->assertInertia(fn ($p) => $p->where('shops.0.name', 'Rahim Print')->where('district', 'brahmanbaria')->missing('shops.0.id'));
    $this->get(route('directory.district', 'dhaka'))->assertInertia(fn ($p) => $p->component('site/ShopArea')->has('shops', 0));
    $this->get(route('directory.shop', $shop->slug))
        ->assertInertia(fn ($p) => $p->component('site/ShopPage')->where('shop.name', 'Rahim Print')->has('crumbs', 3))
        ->assertSee('<meta property="og:title" content="Rahim Print', false);
});

test('a shop name cannot put links or tags on the page', function () {
    $shop = listedShop('[Free](https://evil.test) <script>alert(1)</script> <b>x</b>');
    $html = $this->get(route('directory.shop', $shop->slug))->assertOk()->getContent();

    expect($html)->not->toContain('href="https://evil.test"')->not->toContain('<script>alert(1)')->not->toContain('<b>x</b>');
});

test('robots.txt points at the sitemap and hides private pages', function () {
    $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('sitemap'))->assertSee('Disallow: /dashboard');
});

test('the owner turns the listing on from the profile with a district from the list', function () {
    [$shop, $owner] = makeShop(['name' => 'Profile Shop']);

    $this->actingAs($owner)->post(route('shop.profile.update'), [
        'name' => 'Profile Shop', 'slug' => $shop->slug, 'is_open' => true,
        'district' => 'atlantis', 'is_listed' => true,
    ])->assertSessionHasErrors('district');

    $this->actingAs($owner)->post(route('shop.profile.update'), [
        'name' => 'Profile Shop', 'slug' => $shop->slug, 'is_open' => true,
        'district' => 'cumilla', 'upazila' => 'Laksam', 'latitude' => 23.24, 'longitude' => 91.12, 'is_listed' => true,
    ])->assertSessionHasNoErrors();

    expect($shop->fresh()->is_listed)->toBeTrue();
    $this->get(route('directory.upazila', ['cumilla', 'laksam']))->assertOk()->assertSee('Profile Shop');
});
