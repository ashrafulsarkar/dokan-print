<?php

use App\Enums\ItemType;
use App\Enums\OrderSource;
use App\Enums\ProcessingStatus;
use App\Models\Order;
use App\Models\PrintJob;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

/*
| NID / card copy without an existing order: from the customer's phone (/s/{slug}/card)
| and the shop's counter tool. Both sides arrive straightened; the shop gets one A4 page.
*/

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop(['name' => 'Rahim Print']);
    $this->shop = putOnPlan($this->shop, 'pro');
});

function sendCard(object $test, array $extra = [])
{
    return $test->post(route('customer.card.store', $test->shop), $extra + [
        'kind' => 'nid', 'front' => cardJpeg(), 'back' => cardJpeg(), 'copies' => 2, 'phone' => '01811111111',
    ], ['Accept' => 'application/json']);
}

test('the customer page offers card copy and the card page opens', function () {
    $this->get(route('customer.shop', $this->shop))
        ->assertInertia(fn ($p) => $p->where('shop.card_url', route('customer.card', $this->shop)));

    $this->get(route('customer.card', $this->shop))->assertOk()
        ->assertInertia(fn ($p) => $p->component('customer/Card')->where('shop.slug', $this->shop->slug));
});

test('a customer card copy becomes one ready A4 card item, priced as a card copy', function () {
    $res = sendCard($this)->assertOk()->assertJsonStructure(['public_id', 'token_no', 'status_url']);

    $order = Order::withoutGlobalScopes()->where('public_id', $res->json('public_id'))->sole();
    $item = $order->items()->withoutGlobalScopes()->sole();

    expect($order->source)->toBe(OrderSource::Web)
        ->and($order->customer_phone)->toBe('01811111111')
        ->and($item->type)->toBe(ItemType::NidCopy)
        ->and($item->original_name)->toBe(__('orders.card_kinds.nid'))
        ->and($item->processing_status)->toBe(ProcessingStatus::Ready)
        ->and($item->paper)->toBe('A4')
        ->and($item->page_count)->toBe(1)
        ->and($item->copies)->toBe(2)
        ->and($item->thumbnail_path)->not->toBeNull()
        // Starter prices: card copy ৳5 each.
        ->and($order->total)->toBe(2 * 500);

    $pdf = (new Parser)->parseContent(Storage::disk('local')->get($item->print_path));
    expect(count($pdf->getPages()))->toBe(1);
});

test('one side is enough; a picture that is not a straightened card is refused', function () {
    sendCard($this, ['back' => null])->assertOk();

    sendCard($this, ['front' => UploadedFile::fake()->createWithContent('a.jpg', jpegBytes(800, 800))])
        ->assertStatus(422)->assertJsonValidationErrors('front');
    sendCard($this, ['back' => UploadedFile::fake()->createWithContent('a.jpg', pngBytes(1011, 638))])
        ->assertStatus(422)->assertJsonValidationErrors('back');
});

test('a passport copy uses the passport page size and refuses card-shaped pictures', function () {
    $page = fn () => UploadedFile::fake()->createWithContent('p.jpg', jpegBytes(1476, 1039));
    $res = sendCard($this, ['kind' => 'passport', 'front' => $page(), 'back' => $page()])->assertOk();

    $item = Order::withoutGlobalScopes()->where('public_id', $res->json('public_id'))->sole()
        ->items()->withoutGlobalScopes()->sole();
    expect($item->type)->toBe(ItemType::NidCopy)
        ->and($item->original_name)->toBe(__('orders.card_kinds.passport'))
        ->and($item->paper)->toBe('A4');

    // The pages are drawn at 125 × 88 mm (FPDF writes points: 125 mm = 354.33 pt).
    preg_match_all('/stream\r?\n(.*?)endstream/s', Storage::disk('local')->get($item->print_path), $streams);
    $content = implode("\n", array_map(fn ($s) => @gzuncompress(rtrim($s)) ?: $s, $streams[1]));
    expect(substr_count($content, '354.33'))->toBeGreaterThanOrEqual(2);

    // A card-sized picture is not a passport page.
    sendCard($this, ['kind' => 'passport', 'back' => null])
        ->assertStatus(422)->assertJsonValidationErrors('front');
});

test('a birth certificate is one photo that fills an upright A4 page', function () {
    $page = fn () => UploadedFile::fake()->createWithContent('b.jpg', jpegBytes(1654, 2339));

    // A leftover back photo is not printed.
    $res = sendCard($this, ['kind' => 'birth', 'front' => $page(), 'back' => $page()])->assertOk();

    $item = Order::withoutGlobalScopes()->where('public_id', $res->json('public_id'))->sole()
        ->items()->withoutGlobalScopes()->sole();
    expect($item->original_name)->toBe(__('orders.card_kinds.birth'))
        ->and($item->paper)->toBe('A4')
        ->and($item->page_count)->toBe(1);

    $raw = Storage::disk('local')->get($item->print_path);
    expect(count((new Parser)->parseContent($raw)->getPages()))->toBe(1);

    // One picture at 210 × 297 mm (595.28 × 841.89 pt) and no line to cut along.
    preg_match_all('/stream\r?\n(.*?)endstream/s', $raw, $streams);
    $content = implode("\n", array_map(fn ($s) => @gzuncompress(rtrim($s)) ?: '', $streams[1]));
    expect(substr_count($content, '595.28 0 0 841.89 0.00 0.00 cm'))->toBe(1)
        ->and(substr_count($content, ' Do'))->toBe(1)
        ->and($content)->not->toContain(' re');

    // A card-shaped picture is not a page.
    sendCard($this, ['kind' => 'birth', 'back' => null])
        ->assertStatus(422)->assertJsonValidationErrors('front');
});

test('the card page is closed without the plan feature or when the shop turns it off', function () {
    $this->shop->forceFill(['settings' => array_merge($this->shop->settings, ['accept_card' => false])])->save();
    $this->get(route('customer.card', $this->shop))->assertNotFound();
    sendCard($this)->assertNotFound();
    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($p) => $p->where('shop.card_url', null));

    $this->shop->forceFill(['settings' => array_merge($this->shop->settings, ['accept_card' => true])])->save();
    $starter = putOnPlan($this->shop, 'starter');
    $this->get(route('customer.card', $starter))->assertNotFound();
});

test('a shop that prints documents automatically also prints a customer card at once', function () {
    pairDevice($this->shop);
    $this->shop->forceFill(['settings' => array_merge($this->shop->settings, ['auto_print_documents' => true])])->save();

    sendCard($this)->assertOk();

    expect(PrintJob::withoutGlobalScopes()->count())->toBe(1);
});

test('the counter tool makes a counter order and can send it to the printer at once', function () {
    $this->actingAs($this->owner)->get(route('dashboard.card-copy'))->assertOk()
        ->assertInertia(fn ($p) => $p->component('dashboard/CardCopy'));

    $this->post(route('dashboard.card-copy.store'), [
        'kind' => 'license', 'front' => cardJpeg(), 'back' => cardJpeg(), 'copies' => 1, 'color' => true,
        'name' => 'Karim', 'print_now' => true,
    ])->assertRedirect(route('dashboard.card-copy'))->assertSessionHasNoErrors();

    $order = Order::withoutGlobalScopes()->sole();
    $item = $order->items()->withoutGlobalScopes()->sole();

    expect($order->source)->toBe(OrderSource::Counter)
        ->and($order->customer_name)->toBe('Karim')
        ->and($item->original_name)->toBe(__('orders.card_kinds.license'))
        ->and($item->color)->toBeTrue()
        ->and(PrintJob::withoutGlobalScopes()->where('order_item_id', $item->id)->count())->toBe(1);

    // Without "print now" it only waits on the board.
    $this->post(route('dashboard.card-copy.store'), ['kind' => 'nid', 'front' => cardJpeg()])->assertRedirect();
    expect(PrintJob::withoutGlobalScopes()->count())->toBe(1);
});

test('the counter tool needs the plan feature', function () {
    putOnPlan($this->shop, 'starter');

    $this->actingAs($this->owner)->get(route('dashboard.card-copy'))->assertRedirect(route('billing'));
});
