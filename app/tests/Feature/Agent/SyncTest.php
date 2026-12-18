<?php

use App\Enums\OrderStatus;
use App\Enums\UploadKind;
use App\Models\Order;
use App\Services\Printing\PrintService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop();
    [, $this->token] = pairDevice($this->shop);
});

function syncDoc($shop): Order
{
    return placeOrder($shop, [['upload_id' => completedUpload($shop, UploadKind::Document, pdfBytes(1), 'doc.pdf', ['page_count' => 1, 'page_count_verified' => true])->id]]);
}

test('a first sync gets the orders in page order and a cursor to go on from', function () {
    $orders = collect(range(1, 3))->map(fn () => syncDoc($this->shop));

    $page = $this->withToken($this->token)->getJson('/api/agent/sync/orders?limit=2')->assertOk()->json();
    expect(array_column($page['orders'], 'id'))->toBe($orders->take(2)->pluck('id')->all())
        ->and($page['more'])->toBeTrue()
        ->and($page['orders'][0])->toHaveKeys(['token_no', 'items', 'status', 'sync_seq']);

    $rest = $this->withToken($this->token)->getJson("/api/agent/sync/orders?after={$page['cursor']}&limit=2")->json();
    expect(array_column($rest['orders'], 'id'))->toBe([$orders[2]->id])
        ->and($rest['more'])->toBeFalse();

    // Nothing new: the cursor stays where it is.
    $empty = $this->withToken($this->token)->getJson("/api/agent/sync/orders?after={$rest['cursor']}")->json();
    expect($empty['orders'])->toBe([])
        ->and($empty['cursor'])->toBe($rest['cursor']);
});

test('a changed order comes again with a higher number; unchanged ones do not', function () {
    $first = syncDoc($this->shop);
    $second = syncDoc($this->shop);
    $cursor = $this->withToken($this->token)->getJson('/api/agent/sync/orders')->json('cursor');

    app(PrintService::class)->queue($first->items->first(), $this->owner);

    $page = $this->withToken($this->token)->getJson("/api/agent/sync/orders?after={$cursor}")->json();
    expect(array_column($page['orders'], 'id'))->toBe([$first->id])
        ->and($page['orders'][0]['sync_seq'])->toBeGreaterThan($cursor)
        ->and($page['orders'][0]['id'])->not->toBe($second->id);
});

test('the agent sees only its own shop', function () {
    [$other] = makeShop();
    syncDoc($other);
    $own = syncDoc($this->shop);

    $ids = array_column($this->withToken($this->token)->getJson('/api/agent/sync/orders')->json('orders'), 'id');
    expect($ids)->toBe([$own->id]);
});

test('a first sync leaves out old finished orders but keeps old open ones', function () {
    $oldDone = syncDoc($this->shop);
    $oldOpen = syncDoc($this->shop);
    Order::withoutGlobalScopes()->whereKey($oldDone->id)->update(['status' => OrderStatus::Delivered, 'created_at' => now()->subDays(40)]);
    Order::withoutGlobalScopes()->whereKey($oldOpen->id)->update(['created_at' => now()->subDays(40)]);

    $ids = array_column($this->withToken($this->token)->getJson('/api/agent/sync/orders')->json('orders'), 'id');
    expect($ids)->toBe([$oldOpen->id]);
});

test('reference data has what the order board needs besides the orders', function () {
    $this->withToken($this->token)->getJson('/api/agent/sync/reference')
        ->assertOk()
        ->assertJsonPath('shop.id', $this->shop->id)
        ->assertJsonStructure(['presets', 'services', 'counters', 'papers', 'savedPhotoDays']);
});

test('sync needs a device token', function () {
    $this->getJson('/api/agent/sync/orders')->assertUnauthorized();
});

test('the order board says how fresh it is, on the same count as the agent\'s cursor', function () {
    syncDoc($this->shop);
    syncDoc($this->shop);
    $cursor = $this->withToken($this->token)->getJson('/api/agent/sync/orders')->json('cursor');

    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->component('dashboard/Orders')->where('sync.seq', $cursor));
});

function offlineAction(array $data): array
{
    return ['client_ref' => strtoupper(Str::random(26)), 'made_at' => now()->subHour()->toIso8601String(), ...$data];
}

test('a change made offline is applied once, even when it is sent again', function () {
    $order = syncDoc($this->shop);
    $action = offlineAction(['order_id' => $order->id, 'action' => 'delivered']);
    $before = $order->refresh()->sync_seq;

    $this->withToken($this->token)->postJson('/api/agent/sync/actions', $action)
        ->assertOk()->assertJson(['outcome' => 'applied', 'reason' => null]);

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Delivered)
        // Handed over when the shop did it, not when the internet came back.
        ->and($order->delivered_at->toIso8601String())->toBe(Carbon\Carbon::parse($action['made_at'])->toIso8601String())
        ->and($order->sync_seq)->toBeGreaterThan($before);

    // The answer was lost: the resend is answered from the record.
    $order->forceFill(['status' => OrderStatus::Received])->save();
    $this->withToken($this->token)->postJson('/api/agent/sync/actions', $action)
        ->assertOk()->assertJson(['outcome' => 'applied']);
    expect($order->refresh()->status)->toBe(OrderStatus::Received)
        ->and(DB::table('offline_order_actions')->count())->toBe(1);
});

test('an offline change never undoes what happened online meanwhile', function () {
    $order = syncDoc($this->shop);
    $order->forceFill(['status' => OrderStatus::Cancelled, 'cancel_reason' => 'customer'])->save();

    $this->withToken($this->token)->postJson('/api/agent/sync/actions', offlineAction(['order_id' => $order->id, 'action' => 'delivered']))
        ->assertOk()->assertJson(['outcome' => 'skipped', 'reason' => 'cancelled']);
    $this->withToken($this->token)->postJson('/api/agent/sync/actions', offlineAction(['order_id' => $order->id, 'action' => 'ready']))
        ->assertOk()->assertJson(['outcome' => 'skipped', 'reason' => 'closed']);

    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled);
});

test('problem, ready and cancel work offline, and need what the dashboard needs', function () {
    $order = syncDoc($this->shop);
    $send = fn (array $d) => $this->withToken($this->token)->postJson('/api/agent/sync/actions', offlineAction(['order_id' => $order->id, ...$d]));

    $send(['action' => 'problem'])->assertUnprocessable()->assertJsonValidationErrors('message');
    $send(['action' => 'problem', 'message' => 'ছবি ঝাপসা'])->assertJson(['outcome' => 'applied']);
    expect($order->refresh()->status)->toBe(OrderStatus::NeedsCustomer);

    $send(['action' => 'ready'])->assertJson(['outcome' => 'applied']);
    expect($order->refresh()->status)->toBe(OrderStatus::Ready)->and($order->problem_message)->toBeNull();

    $send(['action' => 'cancel'])->assertJsonValidationErrors('reason');
    $send(['action' => 'cancel', 'reason' => 'আসেনি'])->assertJson(['outcome' => 'applied']);
    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled);

    $send(['action' => 'paid'])->assertJsonValidationErrors('action');
});

test('another shop\'s order is not touched', function () {
    [$other] = makeShop();
    $theirs = syncDoc($other);

    $this->withToken($this->token)->postJson('/api/agent/sync/actions', offlineAction(['order_id' => $theirs->id, 'action' => 'delivered']))
        ->assertOk()->assertJson(['outcome' => 'skipped', 'reason' => 'missing']);
    expect($theirs->refresh()->status)->not->toBe(OrderStatus::Delivered);
});
