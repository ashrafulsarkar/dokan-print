<?php

use Illuminate\Support\Facades\Route;

/*
| Limits per IP need the visitor's own IP, not that of the Cloudflare proxy in front.
*/

function seenIp($test, string $connection, array $headers): string
{
    Route::get('_test/ip', fn () => request()->ip().' '.request()->getHost());

    return $test->withServerVariables(['REMOTE_ADDR' => $connection])->get('/_test/ip', $headers)->getContent();
}

test('through Cloudflare the visitor is the one Cloudflare saw', function (string $proxy) {
    expect(seenIp($this, $proxy, ['X-Forwarded-For' => '203.0.113.7']))->toStartWith('203.0.113.7 ')
        // Whatever the visitor made up comes first; Cloudflare adds the real one after it.
        ->and(seenIp($this, $proxy, ['X-Forwarded-For' => '1.2.3.4, 203.0.113.7']))->toStartWith('203.0.113.7 ')
        ->and(seenIp($this, $proxy, ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Host' => 'evil.test']))->not->toContain('evil.test');
})->with(['172.70.1.2', '2606:4700::1']);

test('a visitor who connects directly cannot pretend to be someone else', function () {
    expect(seenIp($this, '198.51.100.9', ['X-Forwarded-For' => '1.2.3.4', 'CF-Connecting-IP' => '1.2.3.4']))->toStartWith('198.51.100.9 ');
});
