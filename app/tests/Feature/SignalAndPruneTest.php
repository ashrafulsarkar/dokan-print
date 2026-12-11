<?php

use App\Enums\UploadKind;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Models\Upload;
use App\Services\Files\FileStore;
use App\Services\Maintenance\FilePruner;
use App\Services\Printing\PrintService;
use App\Services\SignalService;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop();
    $this->signals = app(SignalService::class);
});

test('signal files count up when orders or prints change', function () {
    $before = $this->signals->current($this->shop);

    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1])->id]], ['name' => 'Karim', 'phone' => '01711111111']);
    $afterOrder = $this->signals->current($this->shop);
    expect($afterOrder)->toBeGreaterThan($before)->and($this->signals->current($order))->toBeGreaterThan(0);

    app(PrintService::class)->queue($order->items->first(), $this->owner);
    expect($this->signals->current($this->shop))->toBeGreaterThan($afterOrder);
});

test('signal files hold only a number — no personal data — under an unguessable name', function () {
    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'secret-name.pdf', ['page_count' => 1])->id]], ['name' => 'Karim', 'phone' => '01711111111', 'note' => 'private']);

    foreach ([$this->shop, $order] as $subject) {
        $path = $this->signals->path($subject);
        $content = file_get_contents($path);

        expect(json_decode($content, true))->toHaveKeys(['v'])->toHaveCount(1)
            ->and($content)->toMatch('/^\{"v":\d+\}$/')
            ->and(basename($path, '.json'))->toMatch('/^[0-9a-f]{32}$/');
    }

    expect($this->signals->tokenFor($this->shop))->not->toBe($this->signals->tokenFor($order));
});

test('bump is atomic and leaves no temp files', function () {
    foreach (range(1, 20) as $i) {
        $this->signals->bump($this->shop);
    }

    $dir = config('dokanprint.signal_dir');
    expect(glob($dir.'/*.tmp'))->toBe([]);
});

test('order files are deleted after the retention time; records and prices stay', function () {
    $order = placeOrder($this->shop, [['upload_id' => processedPhotoUpload($this->shop)->id]]);
    $item = $order->items->first();
    $files = app(FileStore::class);
    $paths = array_filter(array_map(fn ($c) => $item->{$c}, OrderItem::FILE_COLUMNS));
    expect($paths)->not->toBeEmpty();

    $this->travel(23)->hours();
    app(FilePruner::class)->run();
    expect($files->exists($item->fresh()->print_path))->toBeTrue();

    $this->travel(2)->hours();
    app(FilePruner::class)->run();

    $item->refresh();
    foreach ($paths as $path) {
        expect($files->exists($path))->toBeFalse();
    }
    expect($item->print_path)->toBeNull()
        ->and($item->line_total)->toBeGreaterThan(0)
        ->and($order->fresh()->files_deleted_at)->not->toBeNull();
});

test('the retention time comes from the admin setting', function () {
    Setting::put('file_retention_hours', 2);
    $order = placeOrder($this->shop, [['upload_id' => completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1])->id]]);

    $this->travel(3)->hours();
    expect(app(FilePruner::class)->run()['orders'])->toBe(1)
        ->and($order->fresh()->files_deleted_at)->not->toBeNull();
});

test('uploads never ordered are removed after 2 hours', function () {
    $upload = completedUpload($this->shop, UploadKind::Document, pdfBytes(1), 'a.pdf');
    $path = $upload->path;

    $this->travel(1)->hours();
    app(FilePruner::class)->run();
    expect(Upload::find($upload->id))->not->toBeNull();

    $this->travel(2)->hours();
    app(FilePruner::class)->run();
    expect(Upload::find($upload->id))->toBeNull()
        ->and(app(FileStore::class)->exists($path))->toBeFalse();
});

test('files:prune can be run by hand', function () {
    $this->artisan('files:prune')->assertSuccessful();
});

test('the doctor command runs', function () {
    Setting::put('last_cron_at', now()->toIso8601String());
    $this->artisan('dokanprint:doctor')->assertSuccessful();
});
