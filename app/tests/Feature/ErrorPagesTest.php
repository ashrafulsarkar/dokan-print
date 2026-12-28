<?php

use Illuminate\Support\Facades\Route;

beforeEach(fn () => $this->withoutVite());

test('an unknown address shows our own page with a way out', function () {
    $this->get('/no-such-page')->assertNotFound()
        ->assertSee(__('errors.404.title'))->assertSee('Page not found')
        ->assertSee('href="/shops"', false)->assertDontSee(__('errors.shop_link'));
});

test('a wrong shop link says to ask the shop', function () {
    $this->get('/s/no-such-shop')->assertNotFound()->assertSee(__('errors.shop_link'));
});

test('the way back is only offered inside our own site', function () {
    $this->get('/no-such-page', ['referer' => url('/faq')])->assertSee('href="'.url('/faq').'"', false);
    $this->get('/no-such-page', ['referer' => 'https://evil.test/x'])->assertDontSee('evil.test');
});

test('the API still answers in JSON', function () {
    $this->getJson('/api/no-such-thing')->assertNotFound()->assertJsonStructure(['message']);
});

test('every error page renders, and a 403 keeps the reason we gave', function (int $code) {
    Route::get('/fails', fn () => abort($code));
    Route::get('/refused', fn () => abort(403, 'কারণ'));

    $this->get('/fails')->assertStatus($code)->assertSee(__("errors.$code.title"))->assertSee(__("errors.$code.text"));
    $this->get('/refused')->assertForbidden()->assertSee('কারণ')->assertDontSee(__('errors.403.text'));
})->with([403, 404, 419, 429, 500, 503]);
