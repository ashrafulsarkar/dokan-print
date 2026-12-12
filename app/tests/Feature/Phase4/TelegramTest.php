<?php

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\TelegramChat;
use App\Models\Upload;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    fakeStorage();
    Notification::fake();
    config([
        'services.telegram.bot_token' => '123:TEST',
        'services.telegram.bot_username' => 'DokanPrintBot',
        'services.telegram.webhook_secret' => 'secret-secret-secret',
    ]);
    [$this->shop, $this->owner] = makeShop(['name' => 'Rahim Print']);
    putOnPlan($this->shop, 'pro');

    $this->pdf = pdfBytes(2);
    $this->jpeg = jpegBytes(900, 1200);
    Http::fake([
        'api.telegram.org/bot123:TEST/getFile' => function (Request $r) {
            return Http::response(['ok' => true, 'result' => ['file_path' => 'files/'.$r['file_id']]]);
        },
        'api.telegram.org/file/bot123:TEST/files/PDF1' => Http::response($this->pdf),
        'api.telegram.org/file/bot123:TEST/files/PHOTO1' => Http::response($this->jpeg),
        'api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]),
    ]);
    $this->updateId = 1000;
});

function tg($test, array $payload, string $secret = 'secret-secret-secret')
{
    return $test->postJson(route('channels.telegram.webhook'), ['update_id' => ++$test->updateId] + $payload, [
        'X-Telegram-Bot-Api-Secret-Token' => $secret,
    ]);
}

function tgMessage(array $extra): array
{
    return ['message' => ['message_id' => random_int(1, 99999), 'chat' => ['id' => 555, 'type' => 'private'], 'from' => ['id' => 555, 'first_name' => 'Karim']] + $extra];
}

function tgLast(): string
{
    $sent = tgSent();

    return (string) end($sent);
}

/** Texts the bot sent to chat 555. */
function tgSent(): array
{
    return collect(Http::recorded())
        ->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/sendMessage'))
        ->map(fn ($pair) => $pair[0]['text'])->values()->all();
}

test('the webhook needs the secret header', function () {
    tg($this, tgMessage(['text' => '/start '.$this->shop->slug]), 'wrong')->assertNotFound();
    expect(TelegramChat::count())->toBe(0);
});

test('a customer opens the shop link, sends a PDF and a photo, and places an order', function () {
    tg($this, tgMessage(['text' => '/start '.$this->shop->slug]))->assertOk();
    expect(TelegramChat::first()->shop_id)->toBe($this->shop->id)
        ->and(tgLast())->toContain('Rahim Print');

    tg($this, tgMessage(['document' => ['file_id' => 'PDF1', 'file_name' => 'form.pdf', 'file_size' => strlen($this->pdf)]]))->assertOk();
    tg($this, tgMessage(['photo' => [['file_id' => 'small', 'file_size' => 10], ['file_id' => 'PHOTO1', 'file_size' => strlen($this->jpeg)]]]))->assertOk();
    tg($this, tgMessage(['text' => 'নীল ব্যাকগ্রাউন্ড দিবেন']))->assertOk();

    expect(TelegramChat::first()->draftUploads())->toHaveCount(2);

    tg($this, ['callback_query' => ['id' => 'cb1', 'data' => 'order', 'message' => ['chat' => ['id' => 555]]]])->assertOk();

    $order = Order::withoutGlobalScopes()->with('items')->sole();
    expect($order->source)->toBe(OrderSource::Telegram)
        ->and($order->items)->toHaveCount(2)
        ->and($order->items->pluck('type')->map->value->sort()->values()->all())->toBe(['document', 'photo_sheet'])
        ->and($order->items->firstWhere('type.value', 'document')->page_count)->toBe(2)
        ->and($order->customer_name)->toBe('Karim')
        ->and($order->customer_note)->toBe('নীল ব্যাকগ্রাউন্ড দিবেন')
        ->and($order->notify_channel)->toBe('telegram')
        ->and($order->notify_to)->toBe('555')
        ->and(TelegramChat::first()->draft)->toBeNull()
        ->and(tgLast())->toContain((string) $order->token_no)->toContain(route('customer.order', $order->public_id));
});

test('the customer hears back in the chat when the order is ready', function () {
    tg($this, tgMessage(['text' => '/start '.$this->shop->slug]));
    tg($this, tgMessage(['document' => ['file_id' => 'PDF1', 'file_name' => 'a.pdf', 'file_size' => 100]]));
    tg($this, ['callback_query' => ['id' => 'cb', 'data' => 'order', 'message' => ['chat' => ['id' => 555]]]]);
    $order = Order::withoutGlobalScopes()->sole();
    Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);

    $order->update(['status' => OrderStatus::Ready]);

    expect(tgLast())->toContain('রেডি')->toContain((string) $order->token_no);
});

test('one answer per album, and the same update is handled once', function () {
    tg($this, tgMessage(['text' => '/start '.$this->shop->slug]));
    $before = count(tgSent());

    foreach (['PHOTO1', 'PHOTO1'] as $i => $id) {
        tg($this, tgMessage(['media_group_id' => 'album1', 'photo' => [['file_id' => $id, 'file_size' => 100]]]));
    }
    expect(count(tgSent()) - $before)->toBe(1)->and(TelegramChat::first()->draftUploads())->toHaveCount(2);

    $payload = ['update_id' => 77] + tgMessage(['photo' => [['file_id' => 'PHOTO1', 'file_size' => 100]]]);
    $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'secret-secret-secret'];
    $this->postJson(route('channels.telegram.webhook'), $payload, $headers)->assertOk();
    $this->postJson(route('channels.telegram.webhook'), $payload, $headers)->assertOk();
    expect(TelegramChat::first()->draftUploads())->toHaveCount(3);
});

test('files without a shop, to a closed shop, or too big are refused politely', function () {
    tg($this, tgMessage(['document' => ['file_id' => 'PDF1', 'file_name' => 'a.pdf', 'file_size' => 100]]));
    expect(tgLast())->toContain(route('directory.index'));

    tg($this, tgMessage(['text' => '/start '.$this->shop->slug]));
    tg($this, tgMessage(['document' => ['file_id' => 'BIG', 'file_name' => 'big.pdf', 'file_size' => 30 * 1024 * 1024]]));
    expect(tgLast())->toContain($this->shop->uploadUrl());

    $this->shop->forceFill(['suspended_at' => now()])->save();
    tg($this, tgMessage(['document' => ['file_id' => 'PDF1', 'file_name' => 'a.pdf', 'file_size' => 100]]));
    expect(tgLast())->toContain('অর্ডার নিচ্ছে না')
        ->and(TelegramChat::first()->draftUploads())->toBeEmpty();
});

test('cancel removes the waiting files', function () {
    tg($this, tgMessage(['text' => '/start '.$this->shop->slug]));
    tg($this, tgMessage(['document' => ['file_id' => 'PDF1', 'file_name' => 'a.pdf', 'file_size' => 100]]));
    tg($this, ['callback_query' => ['id' => 'cb', 'data' => 'cancel', 'message' => ['chat' => ['id' => 555]]]]);

    expect(TelegramChat::first()->draft)->toBeNull()
        ->and(Upload::withoutGlobalScopes()->count())->toBe(0);
});

test('the customer page and the poster show the bot link only when the bot is set up', function () {
    $link = 'https://t.me/DokanPrintBot?start='.$this->shop->slug;

    $this->get(route('customer.shop', $this->shop))
        ->assertInertia(fn ($page) => $page->where('shop.telegram_url', $link));
    $this->actingAs($this->owner)->get(route('shop.poster'))
        ->assertInertia(fn ($page) => $page->where('telegram_url', $link));

    config(['services.telegram.bot_token' => null]);
    auth()->logout();
    $this->get(route('customer.shop', $this->shop))
        ->assertInertia(fn ($page) => $page->where('shop.telegram_url', null));
});
