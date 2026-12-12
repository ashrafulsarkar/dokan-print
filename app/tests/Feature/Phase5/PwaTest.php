<?php

/*
| Shop owner's installable app (Phase 5): manifest, icons and the offline page.
*/

test('the manifest makes the dashboard installable', function () {
    $res = $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json');

    expect($res->json('start_url'))->toBe('/dashboard')
        ->and($res->json('display'))->toBe('standalone')
        ->and($res->json('short_name'))->toBe(config('app.name'))
        ->and(collect($res->json('icons'))->pluck('sizes')->all())->toContain('192x192', '512x512')
        ->and(collect($res->json('icons'))->pluck('purpose')->filter()->all())->toContain('maskable');

    foreach ($res->json('icons') as $icon) {
        $path = public_path(ltrim($icon['src'], '/'));
        expect(is_file($path))->toBeTrue();
        [$w, $h] = getimagesize($path);
        expect("{$w}x{$h}")->toBe($icon['sizes']);
    }
});

test('every page links the manifest', function () {
    [, $owner] = makeShop();
    $this->actingAs($owner)->get(route('dashboard'))->assertSee('rel="manifest"', false)->assertSee('theme-color', false);
});

test('the offline page works without logging in', function () {
    $this->get('/offline')->assertOk()->assertSee(__('ui.pwa.offline_title'));
});

test('the service worker keeps the offline page but never caches pages', function () {
    $sw = file_get_contents(public_path('sw.js'));
    expect($sw)->toContain("'/offline'")->toContain("mode === 'navigate'");
});
