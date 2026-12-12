<?php

namespace App\Services\Photos;

use App\Enums\ItemType;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessingStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SavedPhoto;
use App\Models\Shop;
use App\Models\User;
use App\Services\Files\FileStore;
use App\Services\Orders\TokenService;
use App\Services\Printing\PrintPricing;
use App\Services\Printing\PrintService;
use App\Services\SignalService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * সংরক্ষিত ছবি (§5.5, §8.11, §15). Only with the customer's own tick (keep_photos) and a
 * phone number; only the final JPEG (never the original or the mask, never NID or
 * documents); at most the shop's saved_photo_days (≤ 30); deleted at once on request.
 */
class SavedPhotoService
{
    public function __construct(
        private FileStore $files,
        private TokenService $tokens,
        private PhotoProcessor $photos,
        private PrintPricing $pricing,
        private PrintService $printing,
        private SignalService $signals,
    ) {}

    /** Keep (or refresh) the final photos of an order once the shop has printed / delivered it. */
    public function capture(Order $order): int
    {
        if (! $order->keep_photos || ! $order->customer_phone) {
            return 0;
        }

        $shop = $order->shop;

        // Saved photos are a plan feature (§10.2): without it nothing is kept.
        if (! $shop->plan()->allows('saved_photos')) {
            return 0;
        }
        $days = max(1, min(30, (int) $shop->saved_photo_days));
        $consentedAt = $order->created_at;
        $expiresAt = $consentedAt->copy()->addDays($days);

        if ($expiresAt->isPast()) {
            return 0;
        }

        $count = 0;

        foreach ($order->items()->withoutGlobalScopes()->get() as $item) {
            // Only processed photos; reprints of a saved photo point back at the original row.
            if ($item->type !== ItemType::PhotoSheet || $item->saved_photo_id || $item->isCombinedSheet()
                || ! $item->final_image_path || ! $this->files->exists($item->final_image_path)) {
                continue;
            }

            $saved = SavedPhoto::withoutGlobalScopes()->firstOrNew(['order_item_id' => $item->id]);

            if ($saved->exists && $saved->deleted_at) {
                continue; // The customer asked us to forget it.
            }

            $hash = $this->files->sha256($item->final_image_path);

            if ($saved->exists && $saved->final_image_path && $this->files->exists($saved->final_image_path)
                && $this->files->sha256($saved->final_image_path) === $hash) {
                continue;
            }

            $dir = $this->files->savedDir($shop->id);
            $this->files->delete($saved->final_image_path, $saved->thumbnail_path);

            $saved->fill([
                'shop_id' => $shop->id,
                'phone' => $order->customer_phone,
                'photo_preset_id' => $item->photo_preset_id,
                'final_image_path' => $this->files->copy($item->final_image_path, $this->files->newPath($dir, 'jpg')),
                'thumbnail_path' => $this->thumbnail($item->final_image_path, $dir),
                'consented_at' => $consentedAt,
                'expires_at' => $expiresAt,
            ])->save();

            $count++;
        }

        return $count;
    }

    /** Active saved photos for a phone number in the current shop, newest first. */
    public function forPhone(string $phone): Collection
    {
        return SavedPhoto::query()
            ->with('photoPreset')
            ->where('phone', $phone)
            ->whereNull('deleted_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->get();
    }

    /** Saved photos that came from this order (for the customer's status page). */
    public function forOrder(Order $order): Collection
    {
        return SavedPhoto::withoutGlobalScopes()
            ->whereIn('order_item_id', $order->items()->withoutGlobalScopes()->pluck('id'))
            ->whereNull('deleted_at')
            ->where('expires_at', '>', now())
            ->get();
    }

    public function delete(SavedPhoto $photo): void
    {
        $this->files->delete($photo->final_image_path, $photo->thumbnail_path);
        $photo->forceFill(['final_image_path' => null, 'thumbnail_path' => null, 'deleted_at' => now()])->save();
    }

    /** "আমার ছবি মুছে দিন" — immediately, and no later capture brings them back. */
    public function forgetOrder(Order $order): int
    {
        $count = 0;

        foreach (SavedPhoto::withoutGlobalScopes()->whereIn('order_item_id', $order->items()->withoutGlobalScopes()->pluck('id'))->whereNull('deleted_at')->get() as $photo) {
            $this->delete($photo);
            $count++;
        }

        $order->forceFill(['keep_photos' => false])->save();

        return $count;
    }

    /** files:prune — expired saved photos go. */
    public function prune(): int
    {
        $expired = SavedPhoto::withoutGlobalScopes()->whereNull('deleted_at')->where('expires_at', '<=', now())->get();

        foreach ($expired as $photo) {
            $this->delete($photo);
        }

        return $expired->count();
    }

    /**
     * "আবার প্রিন্ট" — a new order built from saved final photos. From the dashboard the shop
     * has already looked at the photo, so it goes straight to the printer; from the customer's
     * status page it waits for review like any photo (§8.1).
     *
     * @param  Collection<int, SavedPhoto>  $photos
     * @param  array<int, int>  $copies  saved photo id → copies
     */
    public function reprint(Shop $shop, Collection $photos, array $copies, ?User $by, ?string $phone = null): Order
    {
        $order = DB::transaction(function () use ($shop, $by, $phone, $photos) {
            [$tokenNo, $tokenDate] = $this->tokens->next($shop);

            return Order::create([
                'shop_id' => $shop->id,
                'token_no' => $tokenNo,
                'token_date' => $tokenDate,
                'customer_phone' => $phone ?? $photos->first()?->phone,
                'customer_name' => Order::withoutGlobalScopes()->where('shop_id', $shop->id)
                    ->where('customer_phone', $phone ?? $photos->first()?->phone)->whereNotNull('customer_name')->latest('id')->value('customer_name'),
                'status' => OrderStatus::Received,
                'payment_status' => PaymentStatus::Unpaid,
                'payment_method' => 'cash',
                'source' => $by ? OrderSource::Counter : OrderSource::Web,
                'keep_photos' => false,
            ]);
        });

        $dir = $this->files->orderDir($shop->id, $order->id);

        foreach ($photos as $photo) {
            if (! $photo->final_image_path || ! $this->files->exists($photo->final_image_path)) {
                continue;
            }

            $item = OrderItem::create([
                'shop_id' => $shop->id,
                'order_id' => $order->id,
                'type' => ItemType::PhotoSheet,
                'original_name' => ($photo->photoPreset?->label() ?? 'photo').'.jpg',
                'mime' => 'image/jpeg',
                'photo_preset_id' => $photo->photo_preset_id,
                'copies' => max(1, min(100, (int) ($copies[$photo->id] ?? $photo->photoPreset?->default_copies ?? 4))),
                'paper' => $shop->default_photo_paper,
                'customer_set' => ['size' => $photo->photo_preset_id, 'copies' => (int) ($copies[$photo->id] ?? 0)],
                'final_image_path' => $this->files->copy($photo->final_image_path, $this->files->newPath($dir, 'jpg')),
                'thumbnail_path' => $photo->thumbnail_path && $this->files->exists($photo->thumbnail_path)
                    ? $this->files->copy($photo->thumbnail_path, $this->files->newPath($dir, 'jpg'))
                    : null,
                'photo_params' => ['source' => 'saved', 'saved_photo_id' => $photo->id],
                'saved_photo_id' => $photo->id,
                'processing_status' => ProcessingStatus::Pending,
            ]);

            $item->load('photoPreset');
            $this->photos->buildOutputs($item);
        }

        $order->load('items.photoPreset', 'shop');
        $this->pricing->priceOrder($order);

        if ($by) {
            $this->printing->printAll($order, $by);
        }

        $this->printing->refreshOrderStatus($order);
        $this->signals->bumpOrder($order);

        return $order->fresh(['items']);
    }

    private function thumbnail(string $finalPath, string $dir): ?string
    {
        $image = @imagecreatefromjpeg($this->files->absolute($finalPath));

        if (! $image) {
            return null;
        }

        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, 240 / max($w, $h));
        $thumb = imagescale($image, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        ob_start();
        imagejpeg($thumb ?: $image, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        if ($thumb) {
            imagedestroy($thumb);
        }

        return $this->files->put($this->files->newPath($dir, 'jpg'), $bytes);
    }
}
