<?php

use App\Models\Shop;
use App\Models\ShopSlugRedirect;
use App\Providers\AppServiceProvider;
use App\Services\PosterService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/*
| The QR code a shop prints carries its link (/s/{slug}). The link must keep working after
| the owner changes it, and it must always be built on the site's own address (APP_URL).
*/

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop(['name' => 'Rahim Print']);
    $this->old = $this->shop->slug;
});

function renameLink(object $test, string $slug)
{
    return $test->actingAs($test->owner)->post(route('shop.profile.update'), [
        'name' => 'Rahim Print', 'slug' => $slug, 'is_open' => true,
    ]);
}

test('after a link change the old link (a printed QR) redirects to the new one', function () {
    renameLink($this, 'rahim-print-new')->assertSessionHasNoErrors();
    auth()->logout();

    expect(ShopSlugRedirect::query()->where('old_slug', $this->old)->value('shop_id'))->toBe($this->shop->id);

    $this->get('/s/'.$this->old.'?counter=7')
        ->assertStatus(301)
        ->assertRedirect(url('/s/rahim-print-new').'?counter=7');
    $this->get('/s/'.$this->old.'/cv')->assertRedirect(url('/s/rahim-print-new/cv'));
    $this->get('/s/rahim-print-new')->assertOk();
    $this->get('/s/nobody-here')->assertNotFound();

    expect(Shop::findBySlug($this->old)?->is($this->shop))->toBeTrue();
});

test('changing back to an old link drops its redirect, and the chain still ends at the shop', function () {
    renameLink($this, 'step-two')->assertSessionHasNoErrors();
    renameLink($this, 'step-three')->assertSessionHasNoErrors();
    auth()->logout();

    $this->get('/s/'.$this->old)->assertRedirect(url('/s/step-three'));
    $this->get('/s/step-two')->assertRedirect(url('/s/step-three'));

    renameLink($this, $this->old)->assertSessionHasNoErrors();
    expect(ShopSlugRedirect::query()->where('old_slug', $this->old)->exists())->toBeFalse();
    auth()->logout();
    $this->get('/s/'.$this->old)->assertOk();
    $this->get('/s/step-three')->assertRedirect(url('/s/'.$this->old));
});

test('another shop cannot take an old link, so printed QR codes never reach the wrong shop', function () {
    renameLink($this, 'rahim-print-new')->assertSessionHasNoErrors();

    [$other, $otherOwner] = makeShop(['name' => 'Karim Print']);
    $this->actingAs($otherOwner)->post(route('shop.profile.update'), [
        'name' => 'Karim Print', 'slug' => $this->old, 'is_open' => true,
    ])->assertSessionHasErrors('slug');

    // A new shop with the same name gets a fresh link too.
    [$same] = makeShop(['name' => 'Rahim Print']);
    expect($same->slug)->not->toBe($this->old)->not->toBe('rahim-print-new');
});

test('posting to an old link is not redirected', function () {
    renameLink($this, 'rahim-print-new')->assertSessionHasNoErrors();
    auth()->logout();

    $this->post('/s/'.$this->old.'/orders', [])->assertNotFound();
});

test('in production the QR link is built on APP_URL, whatever host the request used', function () {
    config(['app.url' => 'https://dokanprint.example']);
    app()->detectEnvironment(fn () => 'production');
    (new AppServiceProvider(app()))->boot();

    try {
        expect($this->shop->uploadUrl())->toBe('https://dokanprint.example/s/'.$this->shop->slug);
        expect(app(PosterService::class)->qrSvgFor($this->shop->uploadUrl()))->toContain('<svg');
    } finally {
        URL::forceRootUrl(null);
        URL::forceScheme(null);
        DB::prohibitDestructiveCommands(false);
        app()->detectEnvironment(fn () => 'testing');
    }
});
