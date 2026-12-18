<?php

use App\Enums\OrderStatus;
use App\Enums\Paper;
use App\Enums\ProcessingStatus;
use App\Enums\UploadKind;
use App\Models\PhotoPreset;
use App\Models\PrintJob;
use App\Services\Files\FileStore;
use App\Services\Photos\SheetBuilder;
use App\Services\Printing\PrintService;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop(['settings' => ['auto_print_documents' => true, 'auto_print_max_pages' => 50, 'auto_print_color' => true]]);
});

test('a valid browser result is accepted and becomes a print sheet', function () {
    $order = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id, 'copies' => 4]]);
    $item = $order->items->first();
    $files = app(FileStore::class);

    expect($item->processing_status)->toBe(ProcessingStatus::Ready)
        ->and($item->photo_params['crop_box']['w'])->toBeGreaterThan(0)
        ->and($item->warnings)->toBe(['blurry'])       // unknown warning names dropped
        ->and($files->mime($item->print_path))->toBe('application/pdf')
        ->and($files->exists($item->mask_path))->toBeTrue()
        ->and($item->paper)->toBe('4R')
        ->and($order->status)->toBe(OrderStatus::Review);
});

test('photos never go to print without review, even with auto-print on', function () {
    $order = placeOrder($this->shop, [
        ['upload_id' => processedPhotoUpload($this->shop)->id],
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(2), 'a.pdf', ['page_count' => 2, 'page_count_verified' => true])->id],
    ]);

    $jobs = PrintJob::all();
    expect($jobs)->toHaveCount(1)
        ->and($jobs->first()->item->isPhoto())->toBeFalse();

    // The system path (no user) refuses photos outright.
    $photo = $order->items->first(fn ($i) => $i->isPhoto());
    expect(fn () => app(PrintService::class)->queue($photo, null))
        ->toThrow(ValidationException::class);
});

test('with photo auto-print on, a photo without warnings prints by itself; one with a warning waits', function () {
    $this->shop->forceFill(['settings' => array_merge($this->shop->settings, ['auto_print_photos' => true])])->save();
    $clean = processedPhotoUpload($this->shop);
    $clean->forceFill(['meta' => array_merge($clean->meta, ['warnings' => []])])->save();

    $order = placeOrder($this->shop->fresh(), [
        ['upload_id' => $clean->id],
        ['upload_id' => processedPhotoUpload($this->shop)->id], // "blurry"
    ]);

    $jobs = PrintJob::all();
    expect($jobs)->toHaveCount(1)
        ->and($jobs->first()->order_item_id)->toBe($order->items->first(fn ($i) => empty($i->warnings))->id);
});

test('auto-print respects the page limit and colour setting', function () {
    $this->shop->forceFill(['settings' => array_merge($this->shop->settings, ['auto_print_max_pages' => 5, 'auto_print_color' => false])])->save();

    placeOrder($this->shop->fresh(), [
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'long.pdf', ['page_count' => 9, 'page_count_verified' => true])->id],
        ['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'color.pdf', ['page_count' => 1, 'page_count_verified' => true])->id, 'color' => true],
    ]);

    expect(PrintJob::count())->toBe(0);
});

test('when browser processing fails the original photo is kept as auto_pending and the order still goes through', function () {
    $upload = completedUpload($this->shop, UploadKind::Photo, jpegBytes(1200, 1600), 'IMG_1.jpg', ['photo_params' => null, 'warnings' => [], 'processed' => false]);

    $order = placeOrder($this->shop, [['upload_id' => $upload->id]]);
    $item = $order->items->first();

    expect($order->token_no)->toBe(1)
        ->and($item->processing_status)->toBe(ProcessingStatus::AutoPending)
        ->and($item->straightened_path)->not->toBeNull()
        ->and($item->final_image_path)->toBeNull()
        ->and($order->status)->toBe(OrderStatus::Processing);
});

test('HEIC originals that the phone could not convert are kept for the dashboard', function () {
    $heic = "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic".str_repeat("\0", 64);
    $upload = completedUpload($this->shop, UploadKind::Photo, $heic, 'IMG.heic', ['processed' => false]);
    $upload->update(['mime' => 'image/heic']);

    $item = placeOrder($this->shop, [['upload_id' => $upload->id]])->items->first();

    expect($item->processing_status)->toBe(ProcessingStatus::AutoPending)
        ->and($item->original_path)->not->toBeNull()
        ->and($item->straightened_path)->toBeNull();
});

test('dangerous browser parameters are rejected', function (array $params) {
    $item = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop, paramOverrides: $params)->id]])->items->first();

    expect($item->processing_status)->toBe(ProcessingStatus::AutoPending)
        ->and($item->final_image_path)->toBeNull()
        ->and($item->photo_params)->toBeNull()
        ->and($item->print_path)->toBeNull();
})->with([
    'crop outside the image' => [['crop_box' => ['x' => 5000, 'y' => 5000, 'w' => 466.67, 'h' => 600]]],
    'crop with wrong ratio' => [['crop_box' => ['x' => 0, 'y' => 0, 'w' => 600, 'h' => 600]]],
    'tiny crop' => [['crop_box' => ['x' => 0, 'y' => 0, 'w' => 7, 'h' => 9]]],
    'NaN in crop' => [['crop_box' => ['x' => 'NaN', 'y' => 0, 'w' => 466.67, 'h' => 600]]],
    'absurd rotation' => [['rotation' => 720]],
    'brightness out of range' => [['brightness' => 900]],
    'script as background' => [['background' => '<script>']],
]);

test('a mask of the wrong size is dropped and the photo waits for the dashboard', function () {
    $item = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop, maskSize: [400, 500])->id]])->items->first();

    expect($item->mask_path)->toBeNull()
        ->and($item->processing_status)->toBe(ProcessingStatus::AutoPending); // white background needs a mask
});

test('a final image that is not the preset size is rejected', function () {
    $item = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop, finalSize: [400, 400])->id]])->items->first();

    expect($item->processing_status)->toBe(ProcessingStatus::AutoPending)->and($item->print_path)->toBeNull();
});

test('a browser result made for a different preset is not trusted', function () {
    $stamp = PhotoPreset::where('slug', 'stamp')->first();
    $upload = processedPhotoUpload($this->shop, $stamp);

    // Customer then picked "passport" — the stamp-sized result must not be printed.
    $item = placeOrder($this->shop, [['upload_id' => $upload->id, 'preset_id' => passport()->id]])->items->first();

    expect($item->photo_preset_id)->toBe(passport()->id)
        ->and($item->processing_status)->toBe(ProcessingStatus::AutoPending);
});

test('the dashboard fallback result is validated the same way and builds the sheet', function () {
    $upload = completedUpload($this->shop, UploadKind::Photo, jpegBytes(800, 1000), 'p.jpg', ['processed' => false]);
    $item = placeOrder($this->shop, [['upload_id' => $upload->id]])->items->first();

    $this->actingAs($this->owner)->post(route('dashboard.items.auto-result', $item), [
        'final' => UploadedFile::fake()->createWithContent('f.jpg', jpegBytes(passport()->width_px, passport()->height_px)),
        'mask' => UploadedFile::fake()->createWithContent('m.png', pngBytes(800, 1000)),
        'photo_params' => json_encode(validPhotoParams(passport())),
        'warnings' => json_encode(['low_res']),
    ])->assertRedirect();

    $item->refresh();
    expect($item->processing_status)->toBe(ProcessingStatus::Ready)
        ->and($item->photo_params['processed_on'])->toBe('dashboard')
        ->and($item->warnings)->toBe(['low_res'])
        ->and($item->order->status)->toBe(OrderStatus::Review);
});

test('the dashboard can report that auto-processing failed too', function () {
    $upload = completedUpload($this->shop, UploadKind::Photo, jpegBytes(800, 1000), 'p.jpg', ['processed' => false]);
    $item = placeOrder($this->shop, [['upload_id' => $upload->id]])->items->first();

    $this->actingAs($this->owner)->post(route('dashboard.items.auto-result', $item), ['failed' => 1])->assertRedirect();

    expect($item->fresh()->processing_status)->toBe(ProcessingStatus::AutoFailed)
        ->and($item->order->fresh()->status)->toBe(OrderStatus::Review);
});

test('changing the size from the review card sends the photo back for auto-processing', function () {
    $item = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id]])->items->first();
    $stamp = PhotoPreset::where('slug', 'stamp')->first();

    $this->actingAs($this->owner)->put(route('dashboard.items.photo-options', $item), ['preset_id' => $stamp->id, 'copies' => 8, 'paper' => '4R'])->assertRedirect();
    expect($item->fresh()->processing_status)->toBe(ProcessingStatus::AutoPending);

    // Copies only → sheet rebuilt immediately.
    $item2 = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id]])->items->first();
    $this->actingAs($this->owner)->put(route('dashboard.items.photo-options', $item2), ['preset_id' => passport()->id, 'copies' => 16, 'paper' => '4R'])->assertRedirect();
    expect($item2->fresh()->processing_status)->toBe(ProcessingStatus::Ready)->and($item2->fresh()->paper_layout['sheets'])->toBe(2);
});

test('the editor save validates and can print in one step', function () {
    $item = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id]])->items->first();

    $this->actingAs($this->owner)->post(route('dashboard.items.photo', $item), [
        'final' => UploadedFile::fake()->createWithContent('f.jpg', jpegBytes(passport()->width_px, passport()->height_px)),
        'mask' => UploadedFile::fake()->createWithContent('m.png', pngBytes(800, 1000)),
        'photo_params' => json_encode(validPhotoParams(passport(), ['background' => '#dbeafe', 'auto' => false])),
        'print' => 1,
    ])->assertRedirect();

    $item->refresh();
    expect($item->edited_by)->toBe($this->owner->id)
        ->and($item->edited_mask_path)->not->toBeNull()
        ->and($item->photo_params['background'])->toBe('#dbeafe')
        ->and($item->latestPrintJob->status->value)->toBe('queued');
});

test('an editor save without a new mask keeps using the stored one for the background', function () {
    $item = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id]])->items->first();
    expect($item->mask_path)->not->toBeNull();

    $this->actingAs($this->owner)->post(route('dashboard.items.photo', $item), [
        'final' => UploadedFile::fake()->createWithContent('f.jpg', jpegBytes(passport()->width_px, passport()->height_px)),
        'photo_params' => json_encode(validPhotoParams(passport(), ['background' => '#e5e7eb', 'auto' => false, 'brightness' => 12])),
    ])->assertRedirect();

    $item->refresh();
    expect($item->processing_status)->toBe(ProcessingStatus::Ready)
        ->and($item->photo_params['background'])->toBe('#e5e7eb')
        ->and($item->photo_params['brightness'])->toBe(12)
        ->and($item->mask_path)->not->toBeNull();
});

test('a passport photo gets a white edge inside the cut line, a visa photo does not', function () {
    $image = imagecreatetruecolor(413, 531);
    imagefill($image, 0, 0, imagecolorallocate($image, 47, 128, 237));
    $path = tempnam(sys_get_temp_dir(), 'photo');
    imagejpeg($image, $path);

    expect(passport()->borderMm())->toBe(1.5)
        ->and(PhotoPreset::where('slug', 'us-visa-2in')->firstOrFail()->borderMm())->toBe(0.0);

    $builder = app(SheetBuilder::class);
    $plain = $builder->build([['path' => $path, 'copies' => 8]], 35, 45, Paper::R4);
    $edged = $builder->build([['path' => $path, 'copies' => 8]], 35, 45, Paper::R4, 1.5);
    $a4 = fn (float $border, int $copies) => $builder->build([['path' => $path, 'copies' => $copies]], 35, 45, Paper::A4, $border)['layout']['per_sheet'];
    expect($a4(0, 30))->toBe(30)->and($a4(1.5, 32))->toBe(32);
    unlink($path);

    // Same cut size, but photos with an edge share one cut line instead of having a gap.
    expect($edged['layout']['cell_w'])->toBe($plain['layout']['cell_w'])
        ->and($plain['layout']['gap'])->toBe(2.0)
        ->and($edged['layout']['gap'])->toBe(0.0)
        ->and($edged['layout']['per_sheet'])->toBe(8);
});
