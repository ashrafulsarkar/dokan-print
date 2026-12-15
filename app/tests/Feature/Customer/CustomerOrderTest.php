<?php

use App\Enums\OrderStatus;
use App\Enums\ProcessingStatus;
use App\Enums\UploadKind;
use App\Services\Files\FileStore;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    fakeStorage();
    [$this->shop] = makeShop();
});

test('the upload page shows the shop and its presets', function () {
    $this->get(route('customer.shop', $this->shop->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('customer/Upload')
            ->where('shop.slug', $this->shop->slug)
            ->has('presets')
            ->where('defaultPresetId', passport()->id));
});

test('a file sent in chunks is joined, checked and turned into an order', function () {
    config(['dokanprint.chunk_bytes' => 1024]);
    $pdf = pdfBytes(3);
    $chunks = str_split($pdf, 1024);

    $uploadId = null;
    foreach ($chunks as $i => $bytes) {
        $payload = ['chunk_index' => $i, 'chunk' => UploadedFile::fake()->createWithContent('blob', $bytes)];
        $payload += $uploadId ? ['upload_id' => $uploadId] : ['kind' => 'document', 'name' => 'form.pdf', 'size' => strlen($pdf), 'total_chunks' => count($chunks)];

        if ($i === count($chunks) - 1) {
            $payload['page_count'] = 3;
        }

        // Re-sending a chunk (weak network retry) is harmless.
        if ($i === 0 && count($chunks) > 1) {
            $first = $this->post(route('customer.uploads.store', $this->shop->slug), $payload)->assertOk()->json();
            $uploadId = $first['upload_id'];
            $this->post(route('customer.uploads.store', $this->shop->slug), ['upload_id' => $uploadId] + $payload)->assertOk();

            continue;
        }

        $response = $this->post(route('customer.uploads.store', $this->shop->slug), $payload)->assertOk()->json();
        $uploadId = $response['upload_id'];
    }

    expect($response['complete'])->toBeTrue()->and($response['page_count'])->toBe(3);

    $order = $this->postJson(route('customer.orders.store', $this->shop->slug), [
        'items' => [['upload_id' => $uploadId]],
    ])->assertOk()->json();

    expect($order['token_no'])->toBe(1)
        ->and($order['estimate'])->not->toBeNull();

    $this->get(route('customer.order', $order['public_id']))->assertOk()
        ->assertInertia(fn ($page) => $page->component('customer/Status')->where('order.stage', 'sent'));
});

test('a file with only the upload (no size or copies) uses the shop defaults', function () {
    $this->shop->update(['default_doc_copies' => 2, 'default_doc_color' => true, 'default_photo_copies' => 6]);

    $order = placeOrder($this->shop->fresh(), [
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1])->id],
        ['upload_id' => processedPhotoUpload($this->shop)->id],
    ]);

    [$doc, $photo] = $order->items->sortBy('id')->values()->all();

    expect($doc->copies)->toBe(2)->and($doc->color)->toBeTrue()->and($doc->paper)->toBe('A4')
        ->and($doc->customer_set)->toBe([])
        ->and($photo->copies)->toBe(6)
        ->and($photo->photo_preset_id)->toBe(passport()->id)
        ->and($photo->customer_set)->toBe([]);
});

test('what the customer did choose is recorded separately from defaults', function () {
    $order = placeOrder($this->shop, [
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1])->id, 'copies' => 3, 'color' => false],
    ]);

    expect($order->items->first()->customer_set)->toBe(['copies' => 3, 'color' => false]);
});

test('tokens start at 1 each day per shop', function () {
    $make = fn () => placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1])->id]]);

    expect($make()->token_no)->toBe(1)->and($make()->token_no)->toBe(2);

    [$other] = makeShop();
    expect(placeOrder($other, [['upload_id' => completedUpload($other, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1])->id]])->token_no)->toBe(1);

    $this->travel(1)->days();
    expect($make()->token_no)->toBe(1);
});

test('password-protected PDFs are refused with a Bangla message', function () {
    $pdf = "%PDF-1.4\n1 0 obj << /Encrypt 2 0 R >> endobj\ntrailer << /Encrypt 2 0 R >>\n%%EOF";

    $this->post(route('customer.uploads.store', $this->shop->slug), [
        'kind' => 'document', 'name' => 'locked.pdf', 'size' => strlen($pdf), 'total_chunks' => 1, 'chunk_index' => 0,
        'chunk' => UploadedFile::fake()->createWithContent('blob', $pdf),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('errors.file.0', __('upload.pdf_password', [], 'bn'));
});

test('files that are not what they claim are refused by content, not extension', function () {
    $fake = 'MZ this is an exe pretending to be a pdf';

    $this->post(route('customer.uploads.store', $this->shop->slug), [
        'kind' => 'document', 'name' => 'virus.pdf', 'size' => strlen($fake), 'total_chunks' => 1, 'chunk_index' => 0,
        'chunk' => UploadedFile::fake()->createWithContent('blob', $fake),
    ], ['Accept' => 'application/json'])->assertStatus(422);
});

test('phone is required when the shop says so', function () {
    $this->shop->forceFill(['settings' => array_merge($this->shop->settings, ['phone_required' => true])])->save();
    $upload = completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1]);

    $this->postJson(route('customer.orders.store', $this->shop->slug), ['items' => [['upload_id' => $upload->id]]])
        ->assertJsonValidationErrors('phone');

    $this->postJson(route('customer.orders.store', $this->shop->slug), ['items' => [['upload_id' => $upload->id]], 'phone' => '01712345678'])
        ->assertOk();
});

test('an upload from another shop cannot be used', function () {
    [$other] = makeShop();
    $upload = completedUpload($other, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1]);

    $this->postJson(route('customer.orders.store', $this->shop->slug), ['items' => [['upload_id' => $upload->id]]])
        ->assertJsonValidationErrors('items');
});

test('word files wait for the agent to convert them', function () {
    $zip = new ZipArchive;
    $tmp = tempnam(sys_get_temp_dir(), 'docx');
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<Types/>');
    $zip->addFromString('word/document.xml', '<w:document/>');
    $zip->close();

    $bytes = file_get_contents($tmp);
    $uploadId = $this->post(route('customer.uploads.store', $this->shop->slug), [
        'kind' => 'document', 'name' => 'cv.docx', 'size' => strlen($bytes), 'total_chunks' => 1, 'chunk_index' => 0,
        'chunk' => UploadedFile::fake()->createWithContent('blob', $bytes),
    ])->assertOk()->json('upload_id');

    $order = placeOrder($this->shop, [['upload_id' => $uploadId]]);
    $item = $order->items->first();

    expect($item->processing_status)->toBe(ProcessingStatus::Processing)
        ->and($item->printJobs()->first()->type->value)->toBe('convert')
        ->and($order->status)->toBe(OrderStatus::Processing);
});

test('a photo of a paper becomes an A4 PDF on the server when the browser could not', function () {
    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, jpegBytes(600, 800), 'page.jpg')->id]]);
    $item = $order->items->first();

    expect($item->processing_status)->toBe(ProcessingStatus::Ready)
        ->and($item->page_count)->toBe(1)
        ->and(app(FileStore::class)->mime($item->print_path))->toBe('application/pdf');
});

test('the status page shows the problem and accepts a new photo on the same token', function () {
    $order = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id]]);
    $order->update(['status' => OrderStatus::NeedsCustomer, 'problem_message' => 'ছবি ঝাপসা']);

    $this->getJson(route('customer.order.status', $order->public_id))
        ->assertJsonPath('stage', 'problem')->assertJsonPath('problem_message', 'ছবি ঝাপসা');

    $this->postJson(route('customer.order.items', $order->public_id), ['items' => [['upload_id' => processedPhotoUpload($this->shop)->id]]])
        ->assertOk()->assertJsonPath('token_no', $order->token_no);

    expect($order->fresh()->items)->toHaveCount(2)->and($order->fresh()->status)->toBe(OrderStatus::Review);
});

test('an order is done for the customer once it is handed over or cancelled', function () {
    $order = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id]]);

    foreach (OrderStatus::cases() as $status) {
        $order->update(['status' => $status]);
        $this->getJson(route('customer.order.status', $order->public_id))
            ->assertJsonPath('done', in_array($status, [OrderStatus::Delivered, OrderStatus::Cancelled], true));
    }
});

test('unknown order ids give 404', function () {
    $this->get(route('customer.order', '01HZZZZZZZZZZZZZZZZZZZZZZZ'))->assertNotFound();
});
