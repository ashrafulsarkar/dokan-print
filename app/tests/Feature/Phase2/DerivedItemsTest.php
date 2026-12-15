<?php

use App\Enums\ItemType;
use App\Enums\OrderStatus;
use App\Enums\UploadKind;
use App\Models\OrderItem;
use App\Models\PhotoPreset;
use App\Models\PrintJob;
use App\Services\Printing\PrintService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Parser;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop();
});

test('NID copy: two card photos become one A4 page; the originals are not printed or charged', function () {
    $order = placeOrder($this->shop, [
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, jpegBytes(1200, 900), 'front.jpg')->id],
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, jpegBytes(1200, 900), 'back.jpg')->id],
    ]);
    [$front, $back] = $order->items->all();

    $this->actingAs($this->owner)
        ->post(route('dashboard.orders.card-copy', $order), ['front' => cardJpeg(), 'back' => cardJpeg(), 'items' => [$front->id, $back->id]])
        ->assertRedirect()->assertSessionHasNoErrors();

    $nid = OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->where('type', ItemType::NidCopy)->sole();
    expect($nid->page_count)->toBe(1)
        ->and($nid->paper)->toBe('A4')
        ->and($front->fresh()->combined_into_id)->toBe($nid->id)
        ->and($front->fresh()->line_total)->toBe(0)
        ->and($order->fresh()->total)->toBe($nid->line_total);

    $pdf = new Parser;
    expect(count($pdf->parseContent(Storage::disk('local')->get($nid->print_path))->getPages()))->toBe(1);

    printEverything($order, $this->owner);
    expect(PrintJob::withoutGlobalScopes()->pluck('order_item_id')->all())->toBe([$nid->id])
        ->and($order->fresh()->status)->toBe(OrderStatus::Ready);

    expect(fn () => app(PrintService::class)->queue($front->fresh(), $this->owner))->toThrow(ValidationException::class);
});

test('a card image that is not a straightened card is refused', function () {
    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, jpegBytes(800, 800), 'x.jpg')->id]]);

    $this->actingAs($this->owner)
        ->post(route('dashboard.orders.card-copy', $order), ['front' => UploadedFile::fake()->createWithContent('a.jpg', jpegBytes(800, 800)), 'items' => [$order->items->first()->id]])
        ->assertSessionHasErrors('front');
    $this->post(route('dashboard.orders.card-copy', $order), ['front' => UploadedFile::fake()->createWithContent('a.jpg', pngBytes(1011, 638)), 'items' => [$order->items->first()->id]])
        ->assertSessionHasErrors('front');

    expect(OrderItem::withoutGlobalScopes()->where('type', ItemType::NidCopy)->count())->toBe(0);
});

test('a birth certificate is made from exactly one photo', function () {
    $order = placeOrder($this->shop, [
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, jpegBytes(900, 1200), 'a.jpg')->id],
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, jpegBytes(900, 1200), 'b.jpg')->id],
    ]);
    [$one, $two] = $order->items->all();
    $page = fn () => UploadedFile::fake()->createWithContent('p.jpg', jpegBytes(1654, 2339));

    // Two photos: refused, so the second one does not disappear from the order.
    $this->actingAs($this->owner)
        ->post(route('dashboard.orders.card-copy', $order), ['kind' => 'birth', 'front' => $page(), 'back' => $page(), 'items' => [$one->id, $two->id]])
        ->assertSessionHasErrors(['back', 'items']);

    $this->post(route('dashboard.orders.card-copy', $order), ['kind' => 'birth', 'front' => $page(), 'items' => [$one->id]])
        ->assertSessionHasNoErrors();

    $copy = OrderItem::withoutGlobalScopes()->where('type', ItemType::NidCopy)->sole();
    expect($copy->original_name)->toBe(__('orders.card_kinds.birth'))
        ->and($one->fresh()->combined_into_id)->toBe($copy->id)
        ->and($two->fresh()->combined_into_id)->toBeNull();
});

test('removing a derived item brings the originals back', function () {
    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, jpegBytes(1200, 900), 'front.jpg')->id]]);
    $source = $order->items->first();
    $this->actingAs($this->owner)->post(route('dashboard.orders.card-copy', $order), ['front' => cardJpeg(), 'items' => [$source->id]]);
    $nid = OrderItem::withoutGlobalScopes()->where('type', ItemType::NidCopy)->sole();

    $this->delete(route('dashboard.items.derived.destroy', $nid))->assertRedirect();

    expect($source->fresh()->combined_into_id)->toBeNull()
        ->and($source->fresh()->line_total)->toBeGreaterThan(0)
        ->and(OrderItem::withoutGlobalScopes()->find($nid->id))->toBeNull();
    $this->delete(route('dashboard.items.derived.destroy', $source))->assertStatus(422);
});

test('file tools: a merged PDF from the browser replaces its sources; non-PDFs are refused', function () {
    $order = placeOrder($this->shop, [
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(2), 'a.pdf', ['page_count' => 2, 'page_count_verified' => true])->id],
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(3), 'b.pdf', ['page_count' => 3, 'page_count_verified' => true])->id],
    ]);
    $ids = $order->items->pluck('id')->all();
    $before = $order->total;

    $this->actingAs($this->owner)->post(route('dashboard.orders.tool-result', $order), [
        'file' => UploadedFile::fake()->createWithContent('merged.pdf', pdfBytes(5)),
        'name' => 'merged.pdf', 'items' => $ids, 'page_count' => 99,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $merged = OrderItem::withoutGlobalScopes()->where('original_name', 'merged.pdf')->sole();
    expect($merged->page_count)->toBe(5) // the server's count wins over the browser's
        ->and($merged->page_count_unverified)->toBeFalse()
        ->and($order->fresh()->total)->toBe($before)
        ->and(OrderItem::withoutGlobalScopes()->whereIn('id', $ids)->whereNull('combined_into_id')->count())->toBe(0);

    $this->post(route('dashboard.orders.tool-result', $order), [
        'file' => UploadedFile::fake()->createWithContent('evil.pdf', '<?php echo 1;'),
        'name' => 'evil.pdf', 'items' => [$merged->id],
    ])->assertSessionHasErrors('file');
});

test('shared sheet: several people\'s photos on one sheet, rebuilt when one changes', function () {
    $order = placeOrder($this->shop, [
        ['upload_id' => processedPhotoUpload($this->shop)->id, 'copies' => 4],
        ['upload_id' => processedPhotoUpload($this->shop)->id, 'copies' => 2],
    ]);
    [$a, $b] = $order->items->all();

    $this->actingAs($this->owner)->post(route('dashboard.orders.combine-photos', $order), ['items' => [$a->id, $b->id]])->assertSessionHasNoErrors();

    $sheet = OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->whereNull('combined_into_id')->sole();
    expect($sheet->isCombinedSheet())->toBeTrue()
        ->and($sheet->copies)->toBe(6)
        ->and($sheet->paper_layout['sheets'])->toBe(1) // 6 passport photos fit one 4R sheet
        ->and($order->fresh()->total)->toBe($sheet->line_total);

    $this->put(route('dashboard.items.photo-options', $b), ['preset_id' => $b->photo_preset_id, 'copies' => 6, 'paper' => '4R'])->assertRedirect();
    expect($sheet->fresh()->copies)->toBe(10)->and($sheet->fresh()->paper_layout['sheets'])->toBe(2);

    printEverything($order, $this->owner);
    expect(PrintJob::withoutGlobalScopes()->pluck('order_item_id')->all())->toBe([$sheet->id]);
});

test('photos of different sizes cannot share a sheet', function () {
    $stamp = PhotoPreset::query()->where('slug', 'stamp')->first();
    $order = placeOrder($this->shop, [
        ['upload_id' => processedPhotoUpload($this->shop)->id],
        ['upload_id' => processedPhotoUpload($this->shop, $stamp)->id, 'preset_id' => $stamp->id],
    ]);

    $this->actingAs($this->owner)->post(route('dashboard.orders.combine-photos', $order), ['items' => $order->items->pluck('id')->all()])
        ->assertSessionHasErrors('items');
});

test('a Word file can be sent to the agent again for conversion', function () {
    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, 'PK fake docx', 'letter.docx')->id]]);
    $item = $order->items->first();
    $item->forceFill(['mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'processing_status' => 'error'])->save();
    PrintJob::withoutGlobalScopes()->update(['status' => 'failed']);

    $this->actingAs($this->owner)->post(route('dashboard.items.convert', $item))->assertRedirect();

    expect(PrintJob::withoutGlobalScopes()->where('type', 'convert')->sole()->status->value)->toBe('queued')
        ->and($item->fresh()->processing_status->value)->toBe('processing');
});
