<?php

namespace App\Services\Maintenance;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Models\Upload;
use App\Services\Files\FileStore;
use App\Services\Photos\SavedPhotoService;
use App\Services\SignalService;
use App\Services\Support\SupportDesk;
use App\Services\Uploads\ChunkedUploadService;

/**
 * Automatic file deletion (§15): order files after 24 hours (setting), unordered uploads and
 * chunks after 2 hours, screenshots of closed support tickets after 30 days. Order records and prices stay; only files go.
 */
class FilePruner
{
    public function __construct(
        private FileStore $files,
        private ChunkedUploadService $uploads,
        private SignalService $signals,
    ) {}

    /** @return array{orders: int, uploads: int, saved_photos: int, support_images: int} */
    public function run(): array
    {
        return [
            'orders' => $this->pruneOrders(),
            'uploads' => $this->pruneUploads(),
            'saved_photos' => app(SavedPhotoService::class)->prune(),
            'support_images' => app(SupportDesk::class)->pruneImages(),
        ];
    }

    public function pruneOrders(): int
    {
        $hours = (int) Setting::get('file_retention_hours', config('dokanprint.file_retention_hours'));
        $count = 0;

        Order::withoutGlobalScopes()
            ->whereNull('files_deleted_at')
            ->where('created_at', '<', now()->subHours($hours))
            ->with(['items' => fn ($q) => $q->withoutGlobalScopes()])
            ->chunkById(100, function ($orders) use (&$count) {
                foreach ($orders as $order) {
                    $this->deleteOrderFiles($order);
                    $count++;
                }
            });

        return $count;
    }

    public function deleteOrderFiles(Order $order): void
    {
        foreach ($order->items as $item) {
            $this->files->delete(...array_map(fn ($c) => $item->{$c}, OrderItem::FILE_COLUMNS));
            $item->forceFill(array_fill_keys(OrderItem::FILE_COLUMNS, null))->save();
        }

        $this->files->disk()->deleteDirectory($this->files->orderDir($order->shop_id, $order->id));
        $order->forceFill(['files_deleted_at' => now()])->save();
        $this->signals->forget($order);
    }

    public function pruneUploads(): int
    {
        $stale = Upload::withoutGlobalScopes()
            ->whereNull('order_item_id')
            ->where('created_at', '<', now()->subMinutes((int) config('dokanprint.upload_ttl_minutes')))
            ->get();

        foreach ($stale as $upload) {
            $this->uploads->discard($upload);
        }

        // Attached upload rows are only bookkeeping; drop them once the item exists.
        Upload::withoutGlobalScopes()
            ->whereNotNull('order_item_id')
            ->where('created_at', '<', now()->subMinutes((int) config('dokanprint.upload_ttl_minutes')))
            ->delete();

        return $stale->count();
    }
}
