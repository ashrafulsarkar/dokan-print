<?php

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppChat;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/*
| WhatsApp Cloud API with fake Meta responses (no real Meta app in tests).
*/

beforeEach(function () {
    fakeStorage();
    Notification::fake();
    config([
        'services.whatsapp.app_id' => '1111',
        'services.whatsapp.app_secret' => 'app-secret',
        'services.whatsapp.config_id' => '2222',
        'services.whatsapp.verify_token' => 'verify-me',
        'services.whatsapp.templates.ready' => 'order_ready',
    ]);
    [$this->shop, $this->owner] = makeShop(['name' => 'Rahim Print']);
    putOnPlan($this->shop, 'pro');

    $this->pdf = pdfBytes(1);
    $this->jpeg = jpegBytes(900, 1200);
    Http::fake([
        'graph.facebook.com/v21.0/oauth/access_token*' => Http::response(['access_token' => 'SHOP-TOKEN']),
        'graph.facebook.com/v21.0/WABA1/subscribed_apps' => Http::response(['success' => true]),
        'graph.facebook.com/v21.0/PHONE1/register' => Http::response(['success' => true]),
        'graph.facebook.com/v21.0/PHONE1?*' => Http::response(['display_phone_number' => '+880 1711-000000', 'verified_name' => 'Rahim Print']),
        'graph.facebook.com/v21.0/PHONE1/messages' => Http::response(['messages' => [['id' => 'wamid.out']]]),
        'graph.facebook.com/v21.0/MEDIA_PDF' => Http::response(['url' => 'https://lookaside.fbsbx.com/pdf', 'mime_type' => 'application/pdf', 'file_size' => strlen($this->pdf)]),
        'graph.facebook.com/v21.0/MEDIA_IMG' => Http::response(['url' => 'https://lookaside.fbsbx.com/img', 'mime_type' => 'image/jpeg', 'file_size' => strlen($this->jpeg)]),
        'graph.facebook.com/v21.0/MEDIA_BIG' => Http::response(['url' => 'https://lookaside.fbsbx.com/big', 'mime_type' => 'application/pdf', 'file_size' => 900 * 1024 * 1024]),
        'lookaside.fbsbx.com/pdf' => Http::response($this->pdf),
        'lookaside.fbsbx.com/img' => Http::response($this->jpeg),
    ]);
});

function waConnect($test): WhatsAppAccount
{
    return WhatsAppAccount::withoutGlobalScopes()->create([
        'shop_id' => $test->shop->id, 'waba_id' => 'WABA1', 'phone_number_id' => 'PHONE1',
        'display_phone' => '+880 1711-000000', 'access_token' => 'SHOP-TOKEN', 'coexistence' => true,
    ]);
}

function waPost($test, array $messages, ?string $signature = null, string $field = 'messages')
{
    $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [[
        'id' => 'WABA1',
        'changes' => [[
            'field' => $field,
            'value' => [
                'messaging_product' => 'whatsapp',
                'metadata' => ['phone_number_id' => 'PHONE1'],
                'contacts' => [['wa_id' => '8801812345678', 'profile' => ['name' => 'Karim']]],
                'messages' => $messages,
            ],
        ]],
    ]]]);

    return $test->call('POST', route('channels.whatsapp.webhook'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $signature ?? 'sha256='.hash_hmac('sha256', $body, 'app-secret'),
    ], $body);
}

function waMsg(string $type, array $content): array
{
    return ['from' => '8801812345678', 'id' => 'wamid.'.bin2hex(random_bytes(6)), 'timestamp' => (string) time(), 'type' => $type, $type => $content];
}

/** Bodies of everything sent to the customer. */
function waSent(): array
{
    return collect(Http::recorded())
        ->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/messages'))
        ->map(fn ($pair) => $pair[0]->data())->values()->all();
}

test('it is off until the Meta app is configured', function () {
    config(['services.whatsapp.app_id' => null]);

    $this->actingAs($this->owner)->get(route('shop.channels'))
        ->assertInertia(fn ($page) => $page->component('shop/Channels')->where('whatsapp.signup', null)->where('whatsapp.account', null));
    $this->actingAs($this->owner)->post(route('shop.channels.whatsapp.connect'), ['code' => 'x', 'waba_id' => '12345', 'phone_number_id' => '12345'])
        ->assertNotFound();
});

test('Meta verifies the webhook with the verify token', function () {
    $this->get(route('channels.whatsapp.verify', ['hub.mode' => 'subscribe', 'hub.verify_token' => 'verify-me', 'hub.challenge' => '4242']))
        ->assertOk()->assertSee('4242');
    $this->get(route('channels.whatsapp.verify', ['hub.mode' => 'subscribe', 'hub.verify_token' => 'nope', 'hub.challenge' => '4242']))
        ->assertForbidden();
});

test('the owner connects a number with embedded signup', function () {
    Http::fake(['graph.facebook.com/v21.0/12345/subscribed_apps' => Http::response(['success' => true]),
        'graph.facebook.com/v21.0/67890?*' => Http::response(['display_phone_number' => '+880 1711-000000', 'verified_name' => 'Rahim Print'])]);

    $this->actingAs($this->owner)->get(route('shop.channels'))
        ->assertInertia(fn ($page) => $page->where('whatsapp.signup.app_id', '1111')->where('whatsapp.signup.config_id', '2222'));

    $this->actingAs($this->owner)->post(route('shop.channels.whatsapp.connect'), [
        'code' => 'ONE-TIME', 'waba_id' => '12345', 'phone_number_id' => '67890', 'coexistence' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $account = WhatsAppAccount::withoutGlobalScopes()->sole();
    expect($account->shop_id)->toBe($this->shop->id)
        ->and($account->access_token)->toBe('SHOP-TOKEN')
        ->and($account->getRawOriginal('access_token'))->not->toContain('SHOP-TOKEN') // encrypted at rest
        ->and($account->display_phone)->toBe('+880 1711-000000')
        ->and($account->coexistence)->toBeTrue();

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth/access_token') && str_contains($r->url(), 'code=ONE-TIME'));
    // A Coexistence number is already live in the Business app: no /register.
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/register'));

    $this->actingAs($this->owner)->get(route('shop.channels'))
        ->assertInertia(fn ($page) => $page->where('whatsapp.account.display_phone', '+880 1711-000000')->missing('whatsapp.account.access_token'));
});

test('staff cannot connect, and one number belongs to one shop', function () {
    [$other] = makeShop(['name' => 'Other']);
    WhatsAppAccount::withoutGlobalScopes()->create(['shop_id' => $other->id, 'waba_id' => 'W', 'phone_number_id' => '67890', 'access_token' => 't']);

    $this->actingAs($this->owner)->post(route('shop.channels.whatsapp.connect'), [
        'code' => 'ONE-TIME', 'waba_id' => '12345', 'phone_number_id' => '67890',
    ])->assertSessionHasErrors('code');

    $staff = makeStaff($this->shop);
    $this->actingAs($staff)->get(route('shop.channels'))->assertForbidden();
});

test('a webhook with a wrong signature is refused', function () {
    waConnect($this);
    waPost($this, [waMsg('text', ['body' => 'hi'])], 'sha256=bad')->assertForbidden();
    expect(WhatsAppChat::withoutGlobalScopes()->count())->toBe(0);
});

test('a customer sends a PDF and a photo to the shop number and orders', function () {
    waConnect($this);

    waPost($this, [waMsg('document', ['id' => 'MEDIA_PDF', 'filename' => 'form.pdf', 'mime_type' => 'application/pdf'])])->assertOk();
    waPost($this, [waMsg('image', ['id' => 'MEDIA_IMG', 'mime_type' => 'image/jpeg', 'caption' => 'দুই কপি'])])->assertOk();

    $chat = WhatsAppChat::withoutGlobalScopes()->sole();
    expect($chat->draftUploads())->toHaveCount(2)
        ->and($chat->name)->toBe('Karim');

    // One "got it" with buttons for the burst, not one per file.
    $buttons = collect(waSent())->where('type', 'interactive');
    expect($buttons)->toHaveCount(1)
        ->and($buttons->first()['interactive']['action']['buttons'][0]['reply']['id'])->toBe('order');

    waPost($this, [waMsg('interactive', ['type' => 'button_reply', 'button_reply' => ['id' => 'order', 'title' => 'অর্ডার দিন']])])->assertOk();

    $order = Order::withoutGlobalScopes()->with('items')->sole();
    expect($order->source)->toBe(OrderSource::Whatsapp)
        ->and($order->shop_id)->toBe($this->shop->id)
        ->and($order->items)->toHaveCount(2)
        ->and($order->customer_name)->toBe('Karim')
        ->and($order->customer_phone)->toBe('01812345678')
        ->and($order->customer_note)->toBe('দুই কপি')
        ->and($order->notify_channel)->toBe('whatsapp')
        ->and($order->notify_to)->toBe('8801812345678')
        ->and(collect(waSent())->last()['text']['body'])->toContain((string) $order->token_no);
});

test('ordinary chat with the shopkeeper gets no bot reply, and echoes are ignored', function () {
    waConnect($this);

    waPost($this, [waMsg('text', ['body' => 'ভাই দোকান কয়টায় খুলবে?'])])->assertOk();
    waPost($this, [waMsg('document', ['id' => 'MEDIA_PDF', 'filename' => 'x.pdf'])], null, 'smb_message_echoes')->assertOk();

    expect(waSent())->toBe([])
        ->and(WhatsAppChat::withoutGlobalScopes()->sole()->draft)->toBeNull();
});

test('the same message delivered twice is handled once; too-big files are refused', function () {
    waConnect($this);
    $msg = waMsg('document', ['id' => 'MEDIA_PDF', 'filename' => 'form.pdf']);

    waPost($this, [$msg]);
    waPost($this, [$msg]);
    expect(WhatsAppChat::withoutGlobalScopes()->sole()->draftUploads())->toHaveCount(1);

    waPost($this, [waMsg('document', ['id' => 'MEDIA_BIG', 'filename' => 'big.pdf'])]);
    expect(WhatsAppChat::withoutGlobalScopes()->sole()->draftUploads())->toHaveCount(1)
        ->and(collect(waSent())->last()['text']['body'])->toContain(route('customer.shop', $this->shop));
});

test('ready goes back as text inside 24 hours, and as the template after', function () {
    waConnect($this);
    waPost($this, [waMsg('document', ['id' => 'MEDIA_PDF', 'filename' => 'form.pdf'])]);
    waPost($this, [waMsg('interactive', ['type' => 'button_reply', 'button_reply' => ['id' => 'order', 'title' => 'x']])]);
    $order = Order::withoutGlobalScopes()->sole();

    $order->update(['status' => OrderStatus::Ready]);
    $last = collect(waSent())->last();
    expect($last['type'])->toBe('text')
        ->and($last['to'])->toBe('8801812345678')
        ->and($last['text']['body'])->toContain((string) $order->token_no);

    // Two days later the 24 h window is closed: only an approved template may go.
    WhatsAppChat::withoutGlobalScopes()->update(['last_inbound_at' => now()->subDays(2)]);
    $order->update(['status' => OrderStatus::Delivered]);
    $order->update(['status' => OrderStatus::Ready]);
    $last = collect(waSent())->last();
    expect($last['type'])->toBe('template')
        ->and($last['template']['name'])->toBe('order_ready')
        ->and($last['template']['components'][0]['parameters'][0]['text'])->toBe((string) $order->token_no);
});

test('the owner disconnects the number', function () {
    waConnect($this);
    Http::fake(['graph.facebook.com/*' => Http::response(['success' => true])]);

    $this->actingAs($this->owner)->delete(route('shop.channels.whatsapp.disconnect'))->assertRedirect();

    expect(WhatsAppAccount::withoutGlobalScopes()->count())->toBe(0);
    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_contains($r->url(), 'WABA1/subscribed_apps'));
});
