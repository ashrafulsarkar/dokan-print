<?php

namespace App\Services\Orders;

use App\Enums\ItemType;
use App\Enums\Paper;
use App\Enums\ProcessingStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Credit\CreditLedger;
use App\Services\Files\FileStore;
use App\Services\Files\PdfInspector;
use App\Services\Photos\SheetBuilder;
use App\Services\Printing\PrintPricing;
use App\Services\Printing\PrintService;
use App\Services\SignalService;
use FPDF;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Items the shop makes out of other items in the same order:
 * - NID / card copy (§7.1): the two straightened card sides → one A4 page at 85.6×54 mm.
 * - File tools (§7.2): merged / trimmed / compressed PDF made in the shop's browser.
 * - A shared photo sheet (§6.4): several people's photos on one sheet to save paper.
 *
 * The source items are not deleted: they point at the new item (combined_into_id), are not
 * printed or charged on their own, and come back if the new item is removed.
 */
class DerivedItems
{
    /** ID-1 card size (NID, driving licence, student ID), ISO/IEC 7810. */
    public const CARD_MM = [85.6, 54.0];

    public function __construct(
        private FileStore $files,
        private PdfInspector $pdf,
        private SheetBuilder $sheets,
        private PrintPricing $pricing,
        private PrintService $printing,
        private SignalService $signals,
        private CreditLedger $ledger,
    ) {}

    /**
     * @param  list<int>  $sourceIds
     */
    public function cardCopy(Order $order, UploadedFile $front, ?UploadedFile $back, array $sourceIds, string $kind = 'nid'): OrderItem
    {
        $sources = $this->sources($order, $sourceIds, fn (OrderItem $i) => $i->type === ItemType::Document);
        $dir = $this->files->orderDir($order->shop_id, $order->id);
        $paths = [];

        foreach (array_filter(['front' => $front, 'back' => $back]) as $side => $file) {
            $abs = $file->getRealPath();
            $info = @getimagesize($abs);

            // A straightened card: a real JPEG, landscape, roughly 85.6:54, sensible size.
            if (! $info || $info[2] !== IMAGETYPE_JPEG || $info[0] < 400 || $info[0] > 3000
                || abs($info[0] / max(1, $info[1]) - self::CARD_MM[0] / self::CARD_MM[1]) > 0.08) {
                $this->files->delete(...array_values($paths));
                throw ValidationException::withMessages([$side => __('orders.errors.nid_invalid')]);
            }

            $paths[$side] = $file->storeAs($dir, basename($this->files->newPath($dir, 'jpg')), 'local');
        }

        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetCreator('DokanPrint');
        $pdf->AddPage();
        $pdf->SetDrawColor(200, 200, 200);
        $pdf->SetLineWidth(0.1);
        [$w, $h] = self::CARD_MM;
        $x = (210 - $w) / 2;
        $y = 20.0;

        // Both sides in the top half of the page (§7.1), a thin outline to cut along.
        foreach ($paths as $path) {
            $pdf->Image($this->files->absolute($path), $x, $y, $w, $h, 'JPG');
            $pdf->Rect($x, $y, $w, $h);
            $y += $h + 10;
        }

        $printPath = $this->files->put($this->files->newPath($dir, 'pdf'), $pdf->Output('S'));
        $first = $sources->first();

        $item = DB::transaction(function () use ($order, $sources, $paths, $printPath, $first, $kind) {
            $item = OrderItem::create([
                'shop_id' => $order->shop_id,
                'order_id' => $order->id,
                'type' => ItemType::NidCopy,
                'original_name' => __('orders.card_kinds.'.$kind),
                'mime' => 'application/pdf',
                'print_path' => $printPath,
                'final_image_path' => $paths['front'],
                'thumbnail_path' => $this->thumbnail($paths['front']),
                'page_count' => 1,
                'copies' => $first?->copies ?? 1,
                'color' => $first?->color ?? false,
                'paper' => Paper::A4->value,
                'photo_params' => ['derived' => true, 'card' => ['kind' => $kind, 'back' => $paths['back'] ?? null]],
                'sha256' => $this->files->sha256($printPath),
                'processing_status' => ProcessingStatus::Ready,
            ]);

            $this->attach($sources, $item);

            return $item;
        });

        $this->changed($order);

        return $item;
    }

    /**
     * A PDF the shop's browser made from this order's files (merge, images → PDF, remove
     * pages, compress). Replaces the sources unless $keepSources.
     *
     * @param  list<int>  $sourceIds
     */
    public function toolResult(Order $order, UploadedFile $file, string $name, array $sourceIds, ?int $browserPages, bool $keepSources = false): OrderItem
    {
        $sources = $this->sources($order, $sourceIds, fn (OrderItem $i) => $i->type === ItemType::Document);
        $dir = $this->files->orderDir($order->shop_id, $order->id);
        $path = $file->storeAs($dir, basename($this->files->newPath($dir, 'pdf')), 'local');

        if ($this->files->mime($path) !== 'application/pdf') {
            $this->files->delete($path);
            throw ValidationException::withMessages(['file' => __('orders.errors.tool_invalid')]);
        }

        $inspected = $this->pdf->inspect($this->files->absolute($path), $browserPages);

        if (! $inspected['page_count'] || $inspected['encrypted']) {
            $this->files->delete($path);
            throw ValidationException::withMessages(['file' => __('orders.errors.tool_invalid')]);
        }

        $first = $sources->first();

        $item = DB::transaction(function () use ($order, $sources, $path, $name, $inspected, $first, $keepSources) {
            $item = OrderItem::create([
                'shop_id' => $order->shop_id,
                'order_id' => $order->id,
                'type' => ItemType::Document,
                'original_name' => $name,
                'original_path' => $path,
                'print_path' => $path,
                'mime' => 'application/pdf',
                'size_bytes' => $this->files->disk()->size($path),
                'sha256' => $this->files->sha256($path),
                'page_count' => $inspected['page_count'],
                'page_count_unverified' => ! $inspected['verified'],
                'copies' => $first?->copies ?? $order->shop->default_doc_copies,
                'color' => $first?->color ?? (bool) $order->shop->default_doc_color,
                'duplex' => $first?->duplex ?? false,
                'paper' => $first?->paper ?? $order->shop->default_doc_paper,
                'customer_set' => $first?->customer_set ?? [],
                'photo_params' => ['derived' => true],
                'processing_status' => ProcessingStatus::Ready,
            ]);

            if (! $keepSources) {
                $this->attach($sources, $item);
            }

            return $item;
        });

        $this->changed($order);

        return $item;
    }

    /**
     * এক শিটে মিশিয়ে — ready photos of the same size, each keeping its own copy count.
     *
     * @param  list<int>  $sourceIds
     */
    public function combinePhotos(Order $order, array $sourceIds): OrderItem
    {
        $sources = $this->sources($order, $sourceIds, fn (OrderItem $i) => $i->isPhoto() && ! $i->isCombinedSheet());
        $first = $sources->first();
        $preset = $first?->photoPreset;

        $ok = $sources->count() >= 2 && $preset && $preset->isPrintable()
            && $sources->every(fn (OrderItem $i) => $i->processing_status === ProcessingStatus::Ready
                && $i->final_image_path
                && $i->photoPreset
                && (float) $i->photoPreset->width_mm === (float) $preset->width_mm
                && (float) $i->photoPreset->height_mm === (float) $preset->height_mm);

        if (! $ok) {
            throw ValidationException::withMessages(['items' => __('orders.errors.combine_mismatch')]);
        }

        $item = DB::transaction(function () use ($order, $sources, $first, $preset) {
            $item = OrderItem::create([
                'shop_id' => $order->shop_id,
                'order_id' => $order->id,
                'type' => ItemType::PhotoSheet,
                'original_name' => __('orders.shared_sheet', ['count' => $sources->count()]),
                'mime' => 'application/pdf',
                'photo_preset_id' => $preset->id,
                'paper' => $first->paper,
                'copies' => $sources->sum('copies'),
                'customer_set' => ['size' => $preset->id, 'copies' => $sources->sum('copies')],
                'photo_params' => ['derived' => true, 'combined' => $sources->pluck('id')->all()],
                'processing_status' => ProcessingStatus::Pending,
            ]);

            $this->attach($sources, $item);

            return $item;
        });

        $this->rebuildSheet($item);
        $this->changed($order);

        return $item;
    }

    /** Re-make a shared sheet after one of its photos changed; dissolve it if no longer valid. */
    public function rebuildSheet(OrderItem $sheet): void
    {
        $sheet->load('photoPreset');
        $members = $sheet->combinedMembers()->with('photoPreset')->get();
        $preset = $sheet->photoPreset;

        $valid = $members->count() >= 2 && $preset && $members->every(fn (OrderItem $i) => $i->processing_status === ProcessingStatus::Ready
            && $i->final_image_path && $this->files->exists($i->final_image_path)
            && (float) $i->photoPreset?->width_mm === (float) $preset->width_mm
            && (float) $i->photoPreset?->height_mm === (float) $preset->height_mm);

        if (! $valid) {
            $this->remove($sheet);

            return;
        }

        $paper = Paper::tryFrom((string) $sheet->paper) ?? Paper::R4;
        $built = $this->sheets->build(
            $members->map(fn (OrderItem $i) => ['path' => $this->files->absolute($i->final_image_path), 'copies' => max(1, $i->copies)])->all(),
            $preset->width_mm,
            $preset->height_mm,
            $paper,
        );

        $this->files->delete($sheet->print_path);
        $path = $this->files->put($this->files->newPath($this->files->orderDir($sheet->shop_id, $sheet->order_id), 'pdf'), $built['pdf']);

        $sheet->forceFill([
            'print_path' => $path,
            'copies' => $members->sum('copies'),
            'paper_layout' => $built['layout'],
            'sheet_copies' => $built['layout']['sheets'],
            'page_count' => $built['layout']['sheets'],
            'sha256' => $this->files->sha256($path),
            'thumbnail_path' => $members->first()->thumbnail_path,
            'processing_status' => ProcessingStatus::Ready,
            'processing_error' => null,
        ])->save();
    }

    /** Remove a derived item: its sources come back as they were. */
    public function remove(OrderItem $item): void
    {
        $order = $item->order;

        DB::transaction(function () use ($item) {
            OrderItem::withoutGlobalScopes()->where('combined_into_id', $item->id)->update(['combined_into_id' => null]);
            $card = $item->photo_params['card'] ?? [];
            $paths = [$item->print_path, $item->final_image_path, $card['back'] ?? null];

            // A shared sheet borrows its members' thumbnail; tool results own their file.
            if (! $item->isCombinedSheet()) {
                $paths[] = $item->thumbnail_path;
            }

            $this->files->delete(...array_unique(array_filter($paths)));
            $item->printJobs()->where('status', 'queued')->delete();
            $item->delete();
        });

        $this->changed($order);
    }

    public function isDerived(OrderItem $item): bool
    {
        return (bool) ($item->photo_params['derived'] ?? false);
    }

    /** @return Collection<int, OrderItem> */
    private function sources(Order $order, array $ids, callable $allowed): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $items = $order->items()->with('photoPreset')->whereIn('id', $ids)->whereNull('combined_into_id')->get()
            ->sortBy(fn (OrderItem $i) => array_search($i->id, $ids, true))->values();

        if ($items->count() !== count($ids) || ! $items->every($allowed)) {
            throw ValidationException::withMessages(['items' => __('orders.errors.tool_invalid')]);
        }

        return $items;
    }

    private function attach(Collection $sources, OrderItem $into): void
    {
        foreach ($sources as $source) {
            $source->forceFill(['combined_into_id' => $into->id])->save();
            $source->printJobs()->where('status', 'queued')->delete();
        }
    }

    private function changed(Order $order): void
    {
        $order->unsetRelation('items');
        $this->pricing->priceOrder($order);
        $this->printing->refreshOrderStatus($order);
        $this->ledger->syncOrder($order);
        $this->signals->bumpOrder($order);
    }

    private function thumbnail(string $jpegPath): ?string
    {
        $image = @imagecreatefromjpeg($this->files->absolute($jpegPath));

        if (! $image) {
            return null;
        }

        $thumb = imagescale($image, 240);
        ob_start();
        imagejpeg($thumb ?: $image, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $this->files->put($this->files->newPath(dirname($jpegPath), 'jpg'), $bytes);
    }
}
