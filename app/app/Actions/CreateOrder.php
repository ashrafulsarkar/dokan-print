<?php

namespace App\Actions;

use App\Enums\ItemType;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\Paper;
use App\Enums\PaymentStatus;
use App\Enums\PrintJobStatus;
use App\Enums\PrintJobType;
use App\Enums\ProcessingStatus;
use App\Enums\UploadKind;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PhotoPreset;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\Upload;
use App\Services\Credit\CreditLedger;
use App\Services\Files\FileStore;
use App\Services\Files\ImagesToPdf;
use App\Services\Orders\TokenService;
use App\Services\Photos\PhotoProcessor;
use App\Services\Printing\PrintPricing;
use App\Services\Printing\PrintService;
use App\Services\SignalService;
use App\Support\ImageSize;
use App\Support\PageRange;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns finished uploads into an order (§5.2–5.3, §14). Anything the customer did not
 * say comes from the shop defaults; what they did say is recorded in customer_set so the
 * dashboard can show a small "default" label on the rest.
 */
class CreateOrder
{
    public function __construct(
        private TokenService $tokens,
        private FileStore $files,
        private PhotoProcessor $photos,
        private ImagesToPdf $imagesToPdf,
        private PrintPricing $pricing,
        private PrintService $printing,
        private SignalService $signals,
        private CreditLedger $ledger,
    ) {}

    /**
     * Offline counter orders (decision 98) also carry client_ref (sent twice → one order),
     * token_no and created_at: the token and time the shop gave while offline.
     *
     * @param  array{items: list<array<string, mixed>>, note?: string|null, name?: string|null, phone?: string|null, keep_photos?: bool, counter_id?: int|null, client_ref?: string|null, token_no?: int|null, created_at?: string|null}  $data
     */
    public function handle(Shop $shop, array $data, OrderSource $source = OrderSource::Web): Order
    {
        $clientRef = $data['client_ref'] ?? null;

        if ($clientRef && ($existing = $shop->orders()->where('client_ref', $clientRef)->first())) {
            return $existing->fresh(['items']);
        }

        $uploads = $this->loadUploads($shop, $data['items']);
        // The agent may send UTC: store it as the app's own wall-clock time.
        $madeAt = isset($data['created_at']) ? Carbon::parse($data['created_at'])->timezone(config('app.timezone')) : null;

        $order = DB::transaction(function () use ($shop, $data, $source, $clientRef, $madeAt) {
            $offline = $clientRef && $madeAt && ! empty($data['token_no']);
            [$tokenNo, $tokenDate] = $offline
                ? $this->tokens->claim($shop, (int) $data['token_no'], $madeAt)
                : $this->tokens->next($shop);

            return tap((new Order)->forceFill(array_filter([
                'client_ref' => $clientRef,
                'offline_token_no' => $offline && $tokenNo !== (int) $data['token_no'] ? (int) $data['token_no'] : null,
                'created_at' => $madeAt,
            ], fn ($v) => $v !== null))->fill([
                'shop_id' => $shop->id,
                'token_no' => $tokenNo,
                'token_date' => $tokenDate,
                'customer_name' => $data['name'] ?? null,
                'customer_phone' => $data['phone'] ?? null,
                'customer_note' => $data['note'] ?? null,
                'status' => OrderStatus::Received,
                'payment_status' => PaymentStatus::Unpaid,
                'payment_method' => 'cash',
                'source' => $source,
                'keep_photos' => (bool) ($data['keep_photos'] ?? false) && ! empty($data['phone']),
                'counter_id' => $data['counter_id'] ?? null,
            ]))->save();
        });

        foreach ($data['items'] as $options) {
            $this->addItem($order, $uploads[$options['upload_id']], $options);
        }

        return $this->afterItemsChanged($order);
    }

    /** Add more uploads to an existing order (customer re-sends a photo after "সমস্যা", §5.4). */
    public function addItems(Order $order, array $items): Order
    {
        $uploads = $this->loadUploads($order->shop, $items);
        $totalBefore = $order->total;
        $order->forceFill(['status' => OrderStatus::Processing, 'problem_message' => null])->save();

        foreach ($items as $options) {
            $this->addItem($order, $uploads[$options['upload_id']], $options);
        }

        $order = $this->afterItemsChanged($order);

        // Paid before, bigger now: what was paid stays received, the rest is due.
        if ($order->payment_status === PaymentStatus::Paid && $order->total > $totalBefore) {
            $order->forceFill(['payment_status' => PaymentStatus::Unpaid, 'paid_amount' => $totalBefore, 'paid_at' => null])->save();
            $this->signals->bumpOrder($order);
        }

        $this->ledger->syncOrder($order);

        return $order;
    }

    private function afterItemsChanged(Order $order): Order
    {
        $order->load('items.photoPreset', 'shop');
        $this->pricing->priceOrder($order);
        $this->printing->refreshOrderStatus($order);
        $this->autoPrint($order);
        $this->signals->bumpOrder($order);

        return $order->fresh(['items']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, Upload>
     */
    private function loadUploads(Shop $shop, array $items): array
    {
        $ids = array_column($items, 'upload_id');
        $uploads = Upload::withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->whereIn('id', $ids)
            ->whereNotNull('completed_at')
            ->whereNull('order_item_id')
            ->get()
            ->keyBy('id');

        if (count($ids) === 0 || $uploads->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['items' => __('upload.expired')]);
        }

        return $uploads->all();
    }

    private function addItem(Order $order, Upload $upload, array $options): OrderItem
    {
        $shop = $order->shop;
        $dir = $this->files->orderDir($shop->id, $order->id);
        $move = function (?string $path, string $ext) use ($dir) {
            return $path && $this->files->exists($path) ? $this->files->move($path, $this->files->newPath($dir, $ext)) : null;
        };

        $source = $move($upload->path, pathinfo((string) $upload->path, PATHINFO_EXTENSION) ?: 'bin');
        $thumb = $move($upload->meta('thumb_path'), 'jpg');
        $customerSet = [];

        $item = new OrderItem([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'original_name' => $upload->original_name,
            'mime' => $upload->mime,
            'size_bytes' => $upload->size_bytes,
            'thumbnail_path' => $thumb,
            'processing_status' => ProcessingStatus::Pending,
        ]);

        if ($upload->kind === UploadKind::Photo) {
            $preset = $this->resolvePreset($shop, $options['preset_id'] ?? null);

            if (! empty($options['preset_id']) && $preset?->id === (int) $options['preset_id']) {
                $customerSet['size'] = $preset->id;
            }

            if (! empty($options['copies'])) {
                $customerSet['copies'] = (int) $options['copies'];
            }

            $item->fill([
                'type' => ItemType::PhotoSheet,
                'photo_preset_id' => $preset?->id,
                'copies' => min(100, (int) ($options['copies'] ?? 0) ?: $shop->default_photo_copies),
                'paper' => $shop->default_photo_paper,
                'customer_set' => $customerSet,
            ]);

            $isRaster = in_array($upload->mime, ['image/jpeg', 'image/png'], true);
            $item->original_path = $isRaster ? null : $source;
            $item->straightened_path = $isRaster ? $source : null;
            $item->save();
            $upload->forceFill(['order_item_id' => $item->id])->save();

            $params = $upload->meta('photo_params');
            $usable = $isRaster && is_array($params) && (int) ($params['preset_id'] ?? 0) === $preset?->id;

            $this->photos->apply($item, [
                'mask' => $move($upload->meta('mask_path'), 'png'),
                'final' => $usable ? $move($upload->meta('final_path'), 'jpg') : null,
                'params' => $usable ? $params : null,
                'warnings' => $upload->meta('warnings', []),
            ]);
        } else {
            foreach (['copies', 'color'] as $key) {
                if (array_key_exists($key, $options) && $options[$key] !== null && $options[$key] !== '') {
                    $customerSet[$key] = $key === 'color' ? (bool) $options[$key] : (int) $options[$key];
                }
            }

            // A card copy (customer card page / counter tool): one A4 page, priced as a card copy.
            $card = $upload->meta('card');

            $item->fill([
                'type' => $card ? ItemType::NidCopy : ItemType::Document,
                'original_name' => $card ? __('orders.card_kinds.'.$card) : $upload->original_name,
                'copies' => min(500, $customerSet['copies'] ?? $shop->default_doc_copies),
                'color' => $customerSet['color'] ?? $shop->default_doc_color,
                'paper' => $card ? Paper::A4->value : $shop->default_doc_paper,
                'duplex' => false,
                'customer_set' => $customerSet,
                'original_path' => $source,
            ]);
            $item->save();
            $upload->forceFill(['order_item_id' => $item->id])->save();

            $this->prepareDocument($item, $upload);
        }

        $this->files->disk()->deleteDirectory($this->files->uploadDir($upload->id));

        return $item;
    }

    private function prepareDocument(OrderItem $item, Upload $upload): void
    {
        $mime = (string) $item->mime;

        if ($mime === 'application/pdf') {
            $item->fill([
                'print_path' => $item->original_path,
                'page_count' => $upload->meta('page_count'),
                'page_count_unverified' => ! $upload->meta('page_count_verified', false),
                'processing_status' => ProcessingStatus::Ready,
            ]);
        } elseif (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $this->imageDocument($item);
        } elseif ($item->isWord()) {
            // The print agent converts Word → PDF (§9.2); until then the item is "processing".
            $item->processing_status = ProcessingStatus::Processing;
            $item->save();
            PrintJob::create([
                'shop_id' => $item->shop_id,
                'order_item_id' => $item->id,
                'type' => PrintJobType::Convert,
                'status' => PrintJobStatus::Queued,
            ]);
        } else {
            $item->fill([
                'processing_status' => ProcessingStatus::Error,
                'processing_error' => __('orders.errors.cannot_open'),
            ]);
        }

        if ($item->print_path) {
            $item->sha256 = $this->files->sha256($item->print_path);
        }

        $item->save();
    }

    /** A photo of a paper sent as a document → A4 PDF with FPDF (browser fallback). */
    private function imageDocument(OrderItem $item): void
    {
        $path = $this->files->absolute($item->original_path);
        $tmp = null;

        if ($item->mime === 'image/webp') {
            $image = function_exists('imagecreatefromwebp') && ImageSize::isDecodable($path) ? @imagecreatefromwebp($path) : false;

            if (! $image) {
                $item->fill(['processing_status' => ProcessingStatus::Error, 'processing_error' => __('orders.errors.cannot_open')]);

                return;
            }

            $tmp = tempnam(sys_get_temp_dir(), 'dp').'.jpg';
            imagejpeg($image, $tmp, 92);
            imagedestroy($image);
            $path = $tmp;
        }

        try {
            $pdf = $this->imagesToPdf->convert([$path]);
            $item->fill([
                'print_path' => $this->files->put($this->files->newPath(dirname($item->original_path), 'pdf'), $pdf),
                'page_count' => 1,
                'processing_status' => ProcessingStatus::Ready,
            ]);
        } catch (\Throwable) {
            $item->fill(['processing_status' => ProcessingStatus::Error, 'processing_error' => __('orders.errors.cannot_open')]);
        } finally {
            if ($tmp) {
                @unlink($tmp);
            }
        }
    }

    private function resolvePreset(Shop $shop, mixed $presetId): ?PhotoPreset
    {
        $enabled = $shop->photoPresets()->where('is_active', true)->get();

        if ($presetId && ($preset = $enabled->firstWhere('id', (int) $presetId))) {
            return $preset;
        }

        return $enabled->firstWhere('id', $shop->default_photo_preset_id)
            ?? $shop->defaultPhotoPreset
            ?? $enabled->first();
    }

    /**
     * Auto-print (§8.1), off by default. Documents within the shop's page and colour limits;
     * photo sheets only when the shop also turned that on, and never a photo with a warning
     * (no face found, blurry, …): those wait for the shop to look.
     */
    private function autoPrint(Order $order): void
    {
        $shop = $order->shop;
        $documents = (bool) $shop->setting('auto_print_documents');
        $photos = (bool) $shop->setting('auto_print_photos');

        if (! $documents && ! $photos) {
            return;
        }

        $printed = false;

        foreach ($order->items as $item) {
            if ($item->processing_status !== ProcessingStatus::Ready || ! $item->print_path) {
                continue;
            }

            if ($item->type === ItemType::PhotoSheet) {
                if ($photos && empty($item->warnings) && ! $item->isCombinedMember() && ! $item->printJobs()->exists()) {
                    $this->printing->queue($item, null);
                    $printed = true;
                }

                continue;
            }

            if (! $documents || ! in_array($item->type, [ItemType::Document, ItemType::NidCopy], true)) {
                continue;
            }

            $pages = PageRange::count($item->page_range, $item->page_count);

            if (! $pages || $pages > (int) $shop->setting('auto_print_max_pages') || $item->page_count_unverified) {
                continue;
            }

            if ($item->color && ! $shop->setting('auto_print_color')) {
                continue;
            }

            $this->printing->queue($item, null);
            $printed = true;
        }

        if ($printed) {
            $order->refresh();
        }
    }
}
