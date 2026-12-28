<?php

use App\Models\Shop;
use App\Services\Devices\DeviceService;
use App\Services\SignalService;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop();
    $this->signals = app(SignalService::class);
});

function enablePush(): void
{
    config(['dokanprint.push' => ['url' => 'https://push.test/', 'secret' => 'shh']]);
}

test('without push settings nothing is sent and agents keep polling', function () {
    Http::fake();
    [, $token] = pairDevice($this->shop);

    $this->withToken($token)->postJson('/api/agent/heartbeat', [])->assertOk()->assertJsonPath('push_url', null);
    Http::assertNothingSent();
});

/** Pairing changes what the board shows, so it bumps the shop's signal file. */
function pairOverHttp(Shop $shop): TestResponse
{
    $code = app(DeviceService::class)->createPairing($shop, 'PC')['code'];

    return test()->postJson('/api/agent/pair', ['code' => $code, 'name' => 'PC'])->assertOk();
}

test('a request that changes a shop sends one message with only the shop token', function () {
    enablePush();
    Http::fake(['push.test/*' => Http::response(status: 204)]);
    $name = $this->signals->tokenFor($this->shop);

    $token = pairOverHttp($this->shop)->json('device_token');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r->url() === 'https://push.test/bump'
        && $r->hasHeader('Authorization', 'Bearer shh')
        && $r->data() === ['tokens' => [$name]]);

    $key = hash_hmac('sha256', "ws:{$name}", 'shh');
    $this->withToken($token)->postJson('/api/agent/heartbeat', [])
        ->assertJsonPath('push_url', "wss://push.test/ws/{$name}?k={$key}");
});

test('a push outage does not break the request', function () {
    enablePush();
    Http::fake(['push.test/*' => Http::failedConnection()]);

    pairOverHttp($this->shop);
    expect($this->signals->current($this->shop))->toBeGreaterThan(0);
});

test('the order board gets the socket address', function () {
    enablePush();
    Http::fake();

    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('signal.push', $this->signals->pushUrl($this->shop)));
});
