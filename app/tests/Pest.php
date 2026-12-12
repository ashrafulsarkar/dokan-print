<?php

use App\Actions\CreateOrder;
use App\Actions\Shops\CreateShop;
use App\Enums\BillingCycle;
use App\Enums\UploadKind;
use App\Models\Order;
use App\Models\PhotoPreset;
use App\Models\Plan;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\Upload;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Devices\DeviceService;
use App\Services\Files\FileStore;
use App\Services\Printing\PrintService;
use Database\Seeders\PhotoPresetSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit', 'Arch');

/*
| Helpers shared by the DokanPrint tests.
*/

function seedCatalog(): void
{
    (new PhotoPresetSeeder)->run();
    (new PlanSeeder)->run();
}

/** A shop with starter prices and presets; returns [shop, owner]. */
function makeShop(array $overrides = []): array
{
    if (PhotoPreset::query()->doesntExist()) {
        seedCatalog();
    }

    $owner = User::factory()->create();
    $shop = app(CreateShop::class)->handle($owner, ['name' => $overrides['name'] ?? 'Test Shop '.Str::random(4)]);

    if (isset($overrides['settings'])) {
        $shop->forceFill(['settings' => array_merge($shop->settings, $overrides['settings'])])->save();
        unset($overrides['settings']);
    }

    unset($overrides['name']);
    if ($overrides) {
        $shop->forceFill($overrides)->save();
    }

    return [$shop->fresh(), $owner];
}

function passport(): PhotoPreset
{
    return PhotoPreset::query()->where('slug', 'bd-passport')->firstOrFail();
}

/** JPEG bytes of the given size (GD). */
function jpegBytes(int $w, int $h, int $quality = 90): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 120, 160, 200));
    imagefilledellipse($img, intdiv($w, 2), intdiv($h, 2), intdiv($w, 2), intdiv($h, 2), imagecolorallocate($img, 220, 170, 140));
    ob_start();
    imagejpeg($img, null, $quality);

    return (string) ob_get_clean();
}

function pngBytes(int $w, int $h): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
    ob_start();
    imagepng($img);

    return (string) ob_get_clean();
}

function pdfBytes(int $pages = 1): string
{
    $pdf = new FPDF;
    $pdf->SetFont('Helvetica', '', 14);
    for ($i = 1; $i <= $pages; $i++) {
        $pdf->AddPage();
        $pdf->Text(20, 20, "Page {$i}");
    }

    return $pdf->Output('S');
}

/** A completed upload, as if all chunks had arrived (skips HTTP). */
function completedUpload(Shop $shop, UploadKind $kind, string $bytes, string $name, array $meta = [], array $extras = []): Upload
{
    $files = app(FileStore::class);
    $upload = Upload::create([
        'shop_id' => $shop->id, 'kind' => $kind, 'original_name' => $name,
        'size_bytes' => strlen($bytes), 'total_chunks' => 1, 'received_chunks' => 1,
    ]);
    $path = $files->put($files->uploadDir($upload->id).'/source.'.pathinfo($name, PATHINFO_EXTENSION), $bytes);

    foreach ($extras as $key => [$ext, $content]) {
        $meta["{$key}_path"] = $files->put($files->uploadDir($upload->id)."/{$key}.{$ext}", $content);
    }

    $upload->forceFill(['path' => $path, 'mime' => $files->mime($path), 'meta' => $meta, 'completed_at' => now()])->save();

    return $upload;
}

/** Valid Photo Engine output for the passport preset on an 800×1000 straightened image. */
function validPhotoParams(PhotoPreset $preset, array $overrides = []): array
{
    $h = 600.0;
    $w = round($h * $preset->width_px / $preset->height_px, 2);

    return array_merge([
        'crop_box' => ['x' => 400 - $w / 2, 'y' => 150, 'w' => $w, 'h' => $h],
        'rotation' => 2.5,
        'background' => '#ffffff',
        'brightness' => 5,
        'contrast' => 0,
        'saturation' => 0,
        'auto' => true,
        'engine_version' => '1.0.0',
        'preset_id' => $preset->id,
    ], $overrides);
}

function processedPhotoUpload(Shop $shop, ?PhotoPreset $preset = null, array $paramOverrides = [], ?array $maskSize = null, ?array $finalSize = null): Upload
{
    $preset ??= passport();
    $maskSize ??= [800, 1000];
    $finalSize ??= [$preset->width_px, $preset->height_px];

    return completedUpload($shop, UploadKind::Photo, jpegBytes(800, 1000), 'photo.jpg', [
        'photo_params' => validPhotoParams($preset, $paramOverrides),
        'warnings' => ['blurry', 'not-a-warning'],
        'processed' => true,
    ], [
        'mask' => ['png', pngBytes(...$maskSize)],
        'final' => ['jpg', jpegBytes(...$finalSize)],
    ]);
}

function placeOrder(Shop $shop, array $items, array $extra = []): Order
{
    return app(CreateOrder::class)->handle($shop, ['items' => $items] + $extra);
}

/** Pair a device for the shop and return [device, token]. */
function pairDevice(Shop $shop, string $name = 'Counter PC'): array
{
    $service = app(DeviceService::class);
    $code = $service->createPairing($shop, $name)['code'];
    $result = $service->pair($code, $name, 'windows', '1.0.0');

    return [$result['device'], $result['token']];
}

function fakeStorage(): void
{
    Storage::fake('local');
}

/** Print every printable item and report each job as printed (what the agent would do). */
function printEverything(Order $order, User $by): Order
{
    $service = app(PrintService::class);
    $service->printAll($order->fresh('items'), $by);

    foreach (PrintJob::withoutGlobalScopes()->whereIn('order_item_id', $order->items()->withoutGlobalScopes()->pluck('id'))->where('status', 'queued')->get() as $job) {
        $job->forceFill(['status' => 'claimed', 'claimed_at' => now(), 'attempts' => 1])->save();
        $service->report($job, 'printed');
    }

    return $order->fresh('items');
}

/** A staff member (accepted) of the shop. */
function makeStaff(Shop $shop): User
{
    $user = User::factory()->create();
    $shop->users()->attach($user->id, ['role' => 'staff', 'invited_at' => now(), 'accepted_at' => now()]);

    return $user;
}

/** A straightened ID card side: JPEG at 85.6:54. */
function cardJpeg(int $w = 1011, ?int $h = null): UploadedFile
{
    $h ??= (int) round($w * 54 / 85.6);

    return UploadedFile::fake()->createWithContent('card.jpg', jpegBytes($w, $h));
}

/** Move a shop to a plan (paid, monthly, a month left) — for plan limit tests. */
function putOnPlan(Shop $shop, string $slug): Shop
{
    app(SubscriptionService::class)->changePlan(
        $shop,
        Plan::query()->where('slug', $slug)->firstOrFail(),
        BillingCycle::Monthly,
        now()->addMonth(),
    );

    return $shop->fresh();
}

/** Set one feature/limit of a plan. */
function setPlanFeature(string $slug, string $key, string|int $value): void
{
    Plan::query()->where('slug', $slug)->firstOrFail()
        ->features()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
}

/** A one-page PDF order (cheapest way to count orders). */
function quickOrder(Shop $shop): Order
{
    return placeOrder($shop, [['upload_id' => completedUpload($shop, UploadKind::Document, pdfBytes(1), 'a.pdf', ['page_count' => 1, 'page_count_verified' => true])->id]]);
}
