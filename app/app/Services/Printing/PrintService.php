<?php

namespace App\Services\Printing;

use App\Enums\ItemType;
use App\Enums\OrderStatus;
use App\Enums\PrintJobStatus;
use App\Enums\PrintJobType;
use App\Enums\ProcessingStatus;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintJob;
use App\Models\Upload;
use App\Models\User;
use App\Services\Counters;
use App\Services\Files\FileStore;
use App\Services\Photos\SavedPhotoService;
use App\Services\SignalService;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Print queue between the dashboard and the desktop agent (§3 data flow, §13.1).
 */
class PrintService
{
    public function __construct(
        private SignalService $signals,
        private FileStore $files,
        private PrintPricing $pricing,
    ) {}

    /**
     * Send an item to the agent. Photos reach here from a person pressing "Print"
     * (review), or from auto-print when the shop turned it on for photos (§8.1).
     */
    public function queue(OrderItem $item, ?User $by): PrintJob
    {
        if ($item->processing_status !== ProcessingStatus::Ready || ! $item->print_path) {
            throw ValidationException::withMessages(['item' => __('orders.errors.not_ready')]);
        }

        if ($item->isCombinedMember()) {
            throw ValidationException::withMessages(['item' => __('orders.errors.on_shared_sheet')]);
        }

        $autoPhoto = $item->type === ItemType::PhotoSheet && $item->order->shop->setting('auto_print_photos');

        if ($by === null && ! $autoPhoto && ! in_array($item->type, [ItemType::Document, ItemType::NidCopy], true)) {
            throw ValidationException::withMessages(['item' => 'Photos must be reviewed before printing.']);
        }

        $job = DB::transaction(function () use ($item) {
            // Replace a job that has not been picked up yet instead of printing twice.
            PrintJob::withoutGlobalScopes()
                ->where('order_item_id', $item->id)
                ->where('type', PrintJobType::Print)
                ->where('status', PrintJobStatus::Queued)
                ->delete();

            return PrintJob::create([
                'shop_id' => $item->shop_id,
                'order_item_id' => $item->id,
                'type' => PrintJobType::Print,
                'status' => PrintJobStatus::Queued,
            ]);
        });

        $order = $item->order;

        if ($by) {
            $order->reviewed_by = $by->id;
        }

        $order->problem_message = null;
        $order->save();

        $this->refreshOrderStatus($order);
        $this->signals->bumpOrder($order);

        return $job;
    }

    /** @return int number of items queued */
    /**
     * Items the agent already printed while offline (decision 98): recorded as printed jobs of
     * that device at that time, so they are not printed again and the order moves on.
     *
     * @param  list<string>  $uploadIds
     */
    public function printedOffline(Order $order, array $uploadIds, Device $device, CarbonInterface $at): void
    {
        $itemIds = Upload::query()->whereIn('id', $uploadIds)->whereNotNull('order_item_id')->pluck('order_item_id');
        $items = $order->items()->whereIn('id', $itemIds)->get();

        foreach ($items as $item) {
            PrintJob::create([
                'shop_id' => $item->shop_id,
                'order_item_id' => $item->id,
                'device_id' => $device->id,
                'type' => PrintJobType::Print,
                'status' => PrintJobStatus::Printed,
                'attempts' => 1,
                'claimed_at' => $at,
                'finished_at' => $at,
            ]);
        }

        if ($items->isNotEmpty()) {
            $this->refreshOrderStatus($order->fresh());
            $this->signals->bumpOrder($order);
        }
    }

    public function printAll(Order $order, User $by): int
    {
        $count = 0;

        foreach ($order->items as $item) {
            if ($item->processing_status === ProcessingStatus::Ready && $item->print_path && ! $item->isCombinedMember()) {
                $this->queue($item, $by);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Atomically hand the next queued job to a device. Two devices asking together never
     * get the same job: the UPDATE only succeeds while the status is still "queued".
     */
    public function claimNext(Device $device): ?PrintJob
    {
        if ($device->paused) {
            return null;
        }

        $candidates = PrintJob::withoutGlobalScopes()
            ->with('item.order')
            ->where('shop_id', $device->shop_id)
            ->where('status', PrintJobStatus::Queued)
            ->orderBy('id')
            ->limit(20)
            ->get();

        foreach ($candidates as $job) {
            $kind = $job->type === PrintJobType::Convert ? 'document' : ($job->item?->isPhoto() ? 'photo' : 'document');

            if (! $device->accepts($kind)) {
                continue;
            }

            // Counters (Phase 5): only this counter's jobs, or jobs without a counter.
            if (! app(Counters::class)->deviceTakes($device->counter_id, $job->item?->order?->counter_id)) {
                continue;
            }

            $claimed = PrintJob::withoutGlobalScopes()
                ->whereKey($job->id)
                ->where('status', PrintJobStatus::Queued)
                ->update([
                    'status' => PrintJobStatus::Claimed->value,
                    'device_id' => $device->id,
                    'claimed_at' => now(),
                    'attempts' => DB::raw('attempts + 1'),
                    'updated_at' => now(),
                ]);

            if ($claimed === 1) {
                return $job->fresh(['item.order']);
            }
        }

        return null;
    }

    /** The /jobs/next response (§13.1). */
    public function payload(PrintJob $job, Device $device): array
    {
        $item = $job->item;
        $order = $item->order;
        $isPhoto = $item->isPhoto();

        if ($job->type === PrintJobType::Convert) {
            return [
                'id' => $job->id,
                'token_no' => $order->token_no,
                'type' => 'convert',
                'kind' => 'document',
                'file_name' => $item->original_name,
                'download_url' => route('agent.jobs.file', $job),
                'sha256' => $item->original_path ? $this->files->sha256($item->original_path) : null,
            ];
        }

        $printer = $isPhoto
            ? ($device->photo_printer ?: $device->document_printer)
            : ($item->color ? ($device->color_printer ?: $device->document_printer) : $device->document_printer);

        return [
            'id' => $job->id,
            'token_no' => $order->token_no,
            'type' => 'print',
            'kind' => $isPhoto ? 'photo' : 'document',
            'page_range' => $isPhoto ? null : $item->page_range,
            'download_url' => route('agent.jobs.file', $job),
            'sha256' => $item->sha256 ?: $this->files->sha256($item->print_path),
            // A photo sheet PDF already holds every copy; documents use the copy count.
            'copies' => $isPhoto ? 1 : max(1, $item->copies),
            'color' => $isPhoto ? true : $item->color,
            'duplex' => $isPhoto ? false : $item->duplex,
            'paper' => $item->paper ?: 'A4',
            'scale' => $isPhoto ? 'noscale' : 'fit',
            'orientation' => $item->orientation,
            'printer' => $printer,
        ];
    }

    public function report(PrintJob $job, string $status, ?string $error = null): PrintJob
    {
        if ($status === 'printed') {
            $job->forceFill(['status' => PrintJobStatus::Printed, 'finished_at' => now(), 'error' => null])->save();
        } else {
            $retry = $job->attempts < (int) config('dokanprint.max_print_attempts');
            $job->forceFill([
                // Automatic retry until 3 failures; after that the dashboard shows a red mark.
                'status' => $retry ? PrintJobStatus::Queued : PrintJobStatus::Failed,
                'device_id' => $retry ? null : $job->device_id,
                'claimed_at' => null,
                'finished_at' => $retry ? null : now(),
                'error' => mb_substr((string) $error, 0, 1000),
            ])->save();

            if ($job->type === PrintJobType::Convert && ! $retry) {
                $job->item->forceFill([
                    'processing_status' => ProcessingStatus::Error,
                    'processing_error' => $error ?: __('orders.errors.convert_failed'),
                ])->save();
            }
        }

        $order = $job->item->order;
        $this->refreshOrderStatus($order);
        $this->signals->bumpOrder($order);

        return $job;
    }

    /** Word → PDF result from the agent (§9.2). */
    public function converted(PrintJob $job, UploadedFile $pdf, int $pageCount): OrderItem
    {
        $item = $job->item;
        $path = $this->files->newPath($this->files->orderDir($item->shop_id, $item->order_id), 'pdf');
        $this->files->disk()->putFileAs(dirname($path), $pdf, basename($path));

        if ($this->files->mime($path) !== 'application/pdf') {
            $this->files->delete($path);
            throw ValidationException::withMessages(['file' => 'Not a PDF.']);
        }

        $item->forceFill([
            'print_path' => $path,
            'page_count' => max(1, $pageCount),
            'page_count_unverified' => false,
            'sha256' => $this->files->sha256($path),
            'processing_status' => ProcessingStatus::Ready,
            'processing_error' => null,
        ])->save();

        $job->forceFill(['status' => PrintJobStatus::Converted, 'finished_at' => now()])->save();

        $order = $item->order;
        $this->pricing->priceOrder($order);
        $this->refreshOrderStatus($order);
        $this->signals->bumpOrder($order);

        return $item;
    }

    /**
     * Derive the order status from its items (§13.1: all printed → ready).
     */
    public function refreshOrderStatus(Order $order): void
    {
        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Delivered], true)) {
            return;
        }

        $order->load('items.latestPrintJob');
        // Photos printed on a shared sheet follow that sheet; manual services are a work list.
        $printable = $order->items->filter(fn (OrderItem $i) => ! $i->isManual()
            && ! $i->isCombinedMember()
            && $i->processing_status !== ProcessingStatus::Error);
        $manual = $order->items->filter(fn (OrderItem $i) => $i->isManual());

        $printing = $printable->contains(fn (OrderItem $i) => in_array($i->latestPrintJob?->status, [PrintJobStatus::Queued, PrintJobStatus::Claimed], true)
            && $i->latestPrintJob?->type === PrintJobType::Print);
        $printablesDone = $printable->every(fn (OrderItem $i) => $i->latestPrintJob?->status === PrintJobStatus::Printed
            // A digital-only file (Teletalk) has nothing to print; it is done once ready.
            || ($i->print_path === null && $i->digital_path !== null && $i->processing_status === ProcessingStatus::Ready));
        $manualDone = $manual->every(fn (OrderItem $i) => $i->done_at !== null);
        $allDone = ($printable->isNotEmpty() || $manual->isNotEmpty()) && $printablesDone && $manualDone
            && ($printable->isEmpty() || $printable->contains(fn (OrderItem $i) => $i->latestPrintJob?->status === PrintJobStatus::Printed) || $manual->isNotEmpty());
        $preparing = $order->items->contains(fn (OrderItem $i) => in_array($i->processing_status, [
            ProcessingStatus::Pending, ProcessingStatus::AutoPending, ProcessingStatus::Processing,
        ], true));

        $status = match (true) {
            $printing => OrderStatus::Printing,
            $allDone => OrderStatus::Ready,
            $order->status === OrderStatus::NeedsCustomer => OrderStatus::NeedsCustomer,
            $preparing => OrderStatus::Processing,
            // Marked ready by hand (printed without the agent) stays ready.
            $order->status === OrderStatus::Ready => OrderStatus::Ready,
            default => OrderStatus::Review,
        };

        if ($order->status !== $status) {
            $order->status = $status;
            $order->save();

            if ($status === OrderStatus::Ready) {
                // The shop has printed what it reviewed: keep the final photos if the customer asked.
                app(SavedPhotoService::class)->capture($order);
            }
        }
    }

    /** Jobs claimed more than 2 minutes ago go back to the queue (agent closed mid-job). */
    public function requeueStale(): int
    {
        $stale = PrintJob::withoutGlobalScopes()
            ->where('status', PrintJobStatus::Claimed)
            ->where('claimed_at', '<', now()->subSeconds((int) config('dokanprint.claim_timeout_seconds')))
            ->get();

        foreach ($stale as $job) {
            $this->report($job, 'failed', 'Agent did not report back in time.');
        }

        return $stale->count();
    }
}
