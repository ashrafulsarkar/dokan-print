<?php

use App\Enums\OrderStatus;
use App\Enums\UploadKind;
use App\Models\Order;
use App\Models\Plan;
use App\Models\SmsMessage;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
| Order SMS through BulkSMSBD, paid by the platform, within each plan's monthly allowance.
*/

beforeEach(function () {
    fakeStorage();
    config(['services.bulksmsbd.api_key' => 'KEY', 'services.bulksmsbd.sender_id' => '8809617000000']);
    [$this->shop, $this->owner] = makeShop(['name' => 'Rahim Print']);
    $this->shop = putOnPlan($this->shop, 'pro');
    $this->smsReply = ['response_code' => 202, 'success_message' => 'SMS Submitted Successfully'];
    Http::fake(['bulksmsbd.net/*' => fn () => Http::response($this->smsReply)]);
});

function smsOrder($test, array $extra = []): Order
{
    $upload = completedUpload($test->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1]);
    $res = $test->postJson(route('customer.orders.store', $test->shop->slug), ['items' => [['upload_id' => $upload->id]]] + $extra);
    $res->assertOk();

    return Order::withoutGlobalScopes()->where('public_id', $res->json('public_id'))->sole();
}

test('the customer page offers SMS only when the gateway is set up and the shop allows it', function () {
    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page->where('shop.sms_available', true));

    $this->shop->forceFill(['settings' => array_merge($this->shop->settings, ['sms_notify' => false])])->save();
    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page->where('shop.sms_available', false));

    $this->shop->forceFill(['settings' => array_merge($this->shop->settings, ['sms_notify' => true])])->save();
    config(['services.bulksmsbd.api_key' => null]);
    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page->where('shop.sms_available', false));
});

test('asking for SMS needs a phone number', function () {
    $upload = completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1]);
    $this->postJson(route('customer.orders.store', $this->shop->slug), ['items' => [['upload_id' => $upload->id]], 'sms' => true])
        ->assertJsonValidationErrors('phone');
});

test('a ready order sends one short SMS to the customer', function () {
    $order = smsOrder($this, ['phone' => '+880 1812-345678', 'sms' => true]);
    expect($order->notify_channel)->toBe('sms')->and($order->notify_to)->toBe('01812345678');

    $order->update(['status' => OrderStatus::Ready]);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => $r['number'] === '8801812345678'
        && $r['type'] === 'unicode'
        && str_contains($r['message'], (string) $order->token_no)
        && str_contains($r['message'], 'Rahim Print'));
    expect(SmsMessage::withoutGlobalScopes()->sole()->status)->toBe('sent');
});

test('without the SMS tick there is no SMS', function () {
    $order = smsOrder($this, ['phone' => '01812345678']);
    $order->update(['status' => OrderStatus::Ready]);

    expect($order->notify_channel)->toBeNull();
    Http::assertNothingSent();
});

test('the monthly allowance stops SMS, and a new month starts again', function () {
    setPlanFeature('pro', 'sms_per_month', 2);
    $orders = collect(range(1, 2))->map(fn () => smsOrder($this, ['phone' => '01812345678', 'sms' => true]));
    $late = smsOrder($this, ['phone' => '01812345678', 'sms' => true]); // placed before the allowance ran out

    $orders->each->update(['status' => OrderStatus::Ready]);
    $late->update(['status' => OrderStatus::Ready]);

    Http::assertSentCount(2);
    expect(SmsMessage::withoutGlobalScopes()->where('status', 'skipped')->count())->toBe(1);

    // The page stops offering it, and a new order does not ask for it.
    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page->where('shop.sms_available', false));
    expect(smsOrder($this, ['phone' => '01812345678', 'sms' => true])->notify_channel)->toBeNull();

    $this->travel(1)->months();
    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page->where('shop.sms_available', true));
});

test('a plan without an SMS allowance gets none', function () {
    Plan::query()->where('slug', 'pro')->firstOrFail()->features()->where('key', 'sms_per_month')->delete();

    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page->where('shop.sms_available', false));
});

test('a gateway error is recorded and not retried as sent', function () {
    $this->smsReply = ['response_code' => 1007, 'error_message' => 'Balance Insufficient'];
    $order = smsOrder($this, ['phone' => '01812345678', 'sms' => true]);

    $order->update(['status' => OrderStatus::Ready]);

    $sms = SmsMessage::withoutGlobalScopes()->sole();
    expect($sms->status)->toBe('failed')->and($sms->error)->toBe('Balance Insufficient');
});

test('the owner sees the usage and can switch SMS off', function () {
    $order = smsOrder($this, ['phone' => '01812345678', 'sms' => true]);
    $order->update(['status' => OrderStatus::Ready]);

    $this->actingAs($this->owner)->get(route('shop.channels'))
        ->assertInertia(fn ($page) => $page->where('sms.used', 1)->where('sms.limit', 300)->where('sms.enabled', true));

    $this->actingAs($this->owner)->put(route('shop.channels.sms'), ['enabled' => false])->assertRedirect();
    expect($this->shop->fresh()->setting('sms_notify'))->toBeFalse();
});
