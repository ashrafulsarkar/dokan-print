<?php

use App\Enums\OrderStatus;
use App\Enums\PrintJobStatus;
use App\Enums\UploadKind;
use App\Models\Device;
use App\Models\Order;
use App\Models\PrintJob;
use App\Services\Devices\DeviceService;
use App\Services\Printing\PrintService;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop();
});

function docOrder($shop, int $pages = 2): Order
{
    return placeOrder($shop, [['upload_id' => completedUpload($shop, UploadKind::Document, pdfBytes($pages), 'doc.pdf', ['page_count' => $pages, 'page_count_verified' => true])->id]]);
}

test('a pairing code works once and gives a device token', function () {
    $this->actingAs($this->owner)->post(route('shop.devices.store'), ['name' => 'Counter PC'])->assertSessionHas('pairing');
    $code = session('pairing')['code'];

    expect($code)->toMatch('/^[A-Z2-9]{8}$/')
        ->and(Device::first()->pairing_code_hash)->toBe(hash('sha256', $code));

    $response = $this->postJson('/api/agent/pair', ['code' => strtolower($code), 'name' => 'Counter PC', 'os' => 'windows', 'version' => '1.0.0'])
        ->assertOk()->assertJsonPath('shop.name', $this->shop->name);

    $token = $response->json('device_token');
    expect(Device::first()->token_hash)->toBe(hash('sha256', $token))
        ->and(Device::first()->pairing_code_hash)->toBeNull();

    $this->postJson('/api/agent/pair', ['code' => $code, 'name' => 'Again'])->assertStatus(422);
});

test('pairing codes expire after 10 minutes', function () {
    $code = app(DeviceService::class)->createPairing($this->shop, 'PC')['code'];
    $this->travel(11)->minutes();

    $this->postJson('/api/agent/pair', ['code' => $code, 'name' => 'PC'])->assertStatus(422);
});

test('pairing is rate limited to 5 per minute per IP', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/agent/pair', ['code' => 'WRONG'.$i, 'name' => 'x'])->assertStatus(422);
    }

    $this->postJson('/api/agent/pair', ['code' => 'WRONG', 'name' => 'x'])->assertStatus(429);
});

test('heartbeat stores printers and returns the printer mapping and signal url', function () {
    [$device, $token] = pairDevice($this->shop);
    $device->update(['document_printer' => 'HP LaserJet M1136']);

    $this->withToken($token)->postJson('/api/agent/heartbeat', ['version' => '1.0.1', 'printers' => ['HP LaserJet M1136', 'Epson L3150'], 'paused' => false])
        ->assertOk()
        ->assertJsonPath('config.document_printer', 'HP LaserJet M1136')
        ->assertJsonPath('config.poll_seconds', 3)
        ->assertJson(fn ($json) => $json->where('signal_url', fn ($url) => str_contains($url, '/sig/'))->etc());

    expect($device->fresh()->printers)->toBe(['HP LaserJet M1136', 'Epson L3150'])
        ->and($device->fresh()->isOnline())->toBeTrue();
});

test('revoked devices and suspended shops get 401', function () {
    [$device, $token] = pairDevice($this->shop);
    $this->withToken($token)->getJson('/api/agent/jobs/next')->assertNoContent();

    app(DeviceService::class)->revoke($device);
    $this->withToken($token)->getJson('/api/agent/jobs/next')->assertUnauthorized();

    [, $token2] = pairDevice($this->shop);
    $this->shop->update(['suspended_at' => now()]);
    $this->withToken($token2)->getJson('/api/agent/jobs/next')->assertUnauthorized();

    $this->withToken('dpa_nonsense')->getJson('/api/agent/jobs/next')->assertUnauthorized();
});

test('a job is claimed only once even when two devices ask together', function () {
    [$a, $tokenA] = pairDevice($this->shop, 'A');
    [$b, $tokenB] = pairDevice($this->shop, 'B');
    $order = docOrder($this->shop);
    app(PrintService::class)->queue($order->items->first(), $this->owner);

    // Simulate the race: both devices see the same queued row, only one UPDATE wins.
    $service = app(PrintService::class);
    $first = $service->claimNext($a);
    $second = $service->claimNext($b);

    expect($first)->not->toBeNull()->and($second)->toBeNull()
        ->and(PrintJob::first()->device_id)->toBe($a->id);

    $this->withToken($tokenB)->getJson('/api/agent/jobs/next')->assertNoContent();
});

test('the full flow: order → review → print → agent prints → ready', function () {
    [$device, $token] = pairDevice($this->shop);
    $device->update(['document_printer' => 'HP']);
    $order = docOrder($this->shop, 3);
    $item = $order->items->first();
    expect($order->status)->toBe(OrderStatus::Review);

    $this->actingAs($this->owner)->post(route('dashboard.items.print', $item))->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Printing);

    $job = $this->withToken($token)->getJson('/api/agent/jobs/next')->assertOk()
        ->assertJsonPath('token_no', $order->token_no)
        ->assertJsonPath('type', 'print')
        ->assertJsonPath('kind', 'document')
        ->assertJsonPath('scale', 'fit')
        ->assertJsonPath('printer', 'HP')
        ->json();

    $file = $this->withToken($token)->get("/api/agent/jobs/{$job['id']}/file")->assertOk();
    expect(hash('sha256', $file->streamedContent()))->toBe($job['sha256']);

    $this->withToken($token)->postJson("/api/agent/jobs/{$job['id']}/status", ['status' => 'printed'])->assertOk();

    expect($order->fresh()->status)->toBe(OrderStatus::Ready);
    $this->getJson(route('customer.order.status', $order->public_id))->assertJsonPath('stage', 'ready');
});

test('photo sheets print with noscale and one copy of the sheet PDF', function () {
    [$device, $token] = pairDevice($this->shop);
    $item = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id, 'copies' => 8]])->items->first();
    app(PrintService::class)->queue($item, $this->owner);

    $this->withToken($token)->getJson('/api/agent/jobs/next')
        ->assertJsonPath('kind', 'photo')->assertJsonPath('scale', 'noscale')
        ->assertJsonPath('copies', 1)->assertJsonPath('paper', '4R');
});

test('failed jobs retry automatically up to 3 times then show red', function () {
    [$device, $token] = pairDevice($this->shop);
    $item = docOrder($this->shop)->items->first();
    app(PrintService::class)->queue($item, $this->owner);

    foreach ([1, 2, 3] as $attempt) {
        $job = $this->withToken($token)->getJson('/api/agent/jobs/next')->assertOk()->json();
        $this->withToken($token)->postJson("/api/agent/jobs/{$job['id']}/status", ['status' => 'failed', 'error' => 'Paper out'])->assertOk();
    }

    $this->withToken($token)->getJson('/api/agent/jobs/next')->assertNoContent();
    expect(PrintJob::first()->status)->toBe(PrintJobStatus::Failed)
        ->and(PrintJob::first()->error)->toBe('Paper out')
        ->and($item->order->fresh()->status)->toBe(OrderStatus::Review);
});

test('jobs claimed more than 2 minutes ago go back to the queue', function () {
    [$device] = pairDevice($this->shop);
    app(PrintService::class)->queue(docOrder($this->shop)->items->first(), $this->owner);
    app(PrintService::class)->claimNext($device);

    $this->travel(3)->minutes();
    expect(app(PrintService::class)->requeueStale())->toBe(1)
        ->and(PrintJob::first()->status)->toBe(PrintJobStatus::Queued);
});

test('only the claiming device may download or report a job', function () {
    [$a, $tokenA] = pairDevice($this->shop, 'A');
    [, $tokenB] = pairDevice($this->shop, 'B');
    app(PrintService::class)->queue(docOrder($this->shop)->items->first(), $this->owner);
    $job = $this->withToken($tokenA)->getJson('/api/agent/jobs/next')->json();

    $this->withToken($tokenB)->get("/api/agent/jobs/{$job['id']}/file")->assertNotFound();
    $this->withToken($tokenB)->postJson("/api/agent/jobs/{$job['id']}/status", ['status' => 'printed'])->assertNotFound();
});

test('devices only take the kinds of work assigned to them', function () {
    [$docs, $tokenDocs] = pairDevice($this->shop, 'Docs');
    $docs->update(['accepts' => ['document']]);
    $photo = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id]])->items->first();
    app(PrintService::class)->queue($photo, $this->owner);

    $this->withToken($tokenDocs)->getJson('/api/agent/jobs/next')->assertNoContent();
});

test('paused devices get no work', function () {
    [$device, $token] = pairDevice($this->shop);
    app(PrintService::class)->queue(docOrder($this->shop)->items->first(), $this->owner);

    $this->withToken($token)->postJson('/api/agent/heartbeat', ['paused' => true])->assertOk();
    $this->withToken($token)->getJson('/api/agent/jobs/next')->assertNoContent();
});

test('word conversion result becomes the printable PDF with a price', function () {
    [$device, $token] = pairDevice($this->shop);
    $zip = new ZipArchive;
    $tmp = tempnam(sys_get_temp_dir(), 'docx');
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $zip->addFromString('word/document.xml', '<w:document/>');
    $zip->close();
    $bytes = file_get_contents($tmp);
    $uploadId = $this->post(route('customer.uploads.store', $this->shop->slug), [
        'kind' => 'document', 'name' => 'cv.docx', 'size' => strlen($bytes), 'total_chunks' => 1, 'chunk_index' => 0,
        'chunk' => UploadedFile::fake()->createWithContent('blob', $bytes),
    ])->json('upload_id');
    $order = placeOrder($this->shop, [['upload_id' => $uploadId]]);

    $job = $this->withToken($token)->getJson('/api/agent/jobs/next')->assertJsonPath('type', 'convert')->json();
    $this->withToken($token)->get("/api/agent/jobs/{$job['id']}/file")->assertOk();

    $this->withToken($token)->post("/api/agent/jobs/{$job['id']}/converted", [
        'file' => UploadedFile::fake()->createWithContent('cv.pdf', pdfBytes(2)),
        'page_count' => 2,
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('page_count', 2);

    $order->refresh();
    expect($order->items->first()->processing_status->value)->toBe('ready')
        ->and($order->total)->toBe(600)
        ->and($order->status)->toBe(OrderStatus::Review);
});

test('counter orders made with a device token land only in that device\'s shop', function () {
    [$other] = makeShop();
    [$device, $token] = pairDevice($this->shop);
    $pdf = pdfBytes(1);

    $uploadId = $this->withToken($token)->post('/api/agent/counter-uploads', [
        'kind' => 'document', 'name' => 'pendrive.pdf', 'size' => strlen($pdf), 'total_chunks' => 1, 'chunk_index' => 0,
        'chunk' => UploadedFile::fake()->createWithContent('blob', $pdf), 'page_count' => 1,
    ], ['Accept' => 'application/json'])->assertOk()->json('upload_id');

    $this->withToken($token)->postJson('/api/agent/counter-orders', ['items' => [['upload_id' => $uploadId, 'copies' => 2]], 'print' => true])
        ->assertCreated()->assertJsonPath('token_no', 1);

    $order = Order::withoutGlobalScopes()->first();
    expect($order->shop_id)->toBe($this->shop->id)
        ->and($order->source->value)->toBe('counter')
        ->and(Order::withoutGlobalScopes()->where('shop_id', $other->id)->count())->toBe(0)
        ->and(PrintJob::withoutGlobalScopes()->count())->toBe(1);

    // An upload belonging to another shop cannot be smuggled into this device's order.
    $foreign = completedUpload($other, UploadKind::Document, pdfBytes(1), 'x.pdf', ['page_count' => 1]);
    $this->withToken($token)->postJson('/api/agent/counter-orders', ['items' => [['upload_id' => $foreign->id]]])
        ->assertJsonValidationErrors('items');
});

test('defaults endpoint returns presets for the counter window', function () {
    [, $token] = pairDevice($this->shop);

    $this->withToken($token)->getJson('/api/agent/defaults')->assertOk()
        ->assertJsonPath('defaults.photo_preset_id', passport()->id)
        ->assertJsonPath('chunk_bytes', 2 * 1024 * 1024);
});

test('without an agent the shop marks the order ready by hand, then hands it over', function () {
    $order = docOrder($this->shop, 2);
    $item = $order->items->first();

    // No agent paired: the print waits in the queue and the order sits in "printing".
    $this->actingAs($this->owner)->post(route('dashboard.items.print', $item))->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Printing)
        ->and(PrintJob::query()->where('status', PrintJobStatus::Queued)->count())->toBe(1);

    $this->post(route('dashboard.orders.ready', $order))->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Ready)
        ->and(PrintJob::query()->where('status', PrintJobStatus::Queued)->count())->toBe(0);
    $this->getJson(route('customer.order.status', $order->public_id))->assertJsonPath('stage', 'ready');

    // A later refresh (e.g. an agent report) keeps it ready.
    app(PrintService::class)->refreshOrderStatus($order->fresh());
    expect($order->fresh()->status)->toBe(OrderStatus::Ready);

    $this->post(route('dashboard.orders.delivered', $order))->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Delivered);

    // Already handed over: cannot be marked ready again.
    $this->post(route('dashboard.orders.ready', $order))->assertStatus(422);
});

it('reports the uploaded agent version, or the setting before the first upload', function () {
    config([
        'dokanprint.agent_manifest' => $file = tempnam(sys_get_temp_dir(), 'agent'),
        'dokanprint.agent_download_url' => 'https://example.test/agent/DokanPrint-Setup.exe',
    ]);
    file_put_contents($file, json_encode(['version' => '1.0.42']));
    expect(app(DeviceService::class)->latestAgentVersion())->toBe('1.0.42')
        ->and(app(DeviceService::class)->installerUrl())->toEndWith('/agent/DokanPrint-Setup.exe?v=1.0.42');

    unlink($file);
    expect(app(DeviceService::class)->latestAgentVersion())->toBe('1.0.0')
        ->and(app(DeviceService::class)->uploadedAgentVersion())->toBeNull()
        ->and(app(DeviceService::class)->installerUrl())->toEndWith('/agent/DokanPrint-Setup.exe');
});
