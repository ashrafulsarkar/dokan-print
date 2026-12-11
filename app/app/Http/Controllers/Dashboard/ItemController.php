<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\ItemType;
use App\Enums\PrintJobStatus;
use App\Enums\PrintJobType;
use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\SavePhotoRequest;
use App\Http\Requests\Dashboard\UpdateDocumentRequest;
use App\Http\Requests\Dashboard\UpdatePhotoOptionsRequest;
use App\Models\OrderItem;
use App\Models\PrintJob;
use App\Services\Credit\CreditLedger;
use App\Services\Files\FileStore;
use App\Services\Orders\DerivedItems;
use App\Services\Photos\PhotoProcessor;
use App\Services\Printing\PrintPricing;
use App\Services\Printing\PrintService;
use App\Services\SignalService;
use App\Support\CurrentShop;
use App\Support\PageRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Per-item actions on the order screen (§8.1, §13.2 shop endpoints). */
class ItemController extends Controller
{
    public function __construct(
        private PrintService $printing,
        private PrintPricing $pricing,
        private SignalService $signals,
        private FileStore $files,
        private PhotoProcessor $photos,
    ) {}

    public function print(Request $request, OrderItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        $this->printing->queue($item, $request->user());

        return back();
    }

    public function updateDocument(UpdateDocumentRequest $request, OrderItem $item): RedirectResponse
    {
        abort_unless(in_array($item->type, [ItemType::Document, ItemType::NidCopy], true), 422);
        $data = $request->validated();
        $data['page_range'] = PageRange::normalize($data['page_range'] ?? null, $item->page_count);

        $item->fill($data)->save();
        $this->afterChange($item);

        return back();
    }

    /** Size / copies / paper from the review card; a new size re-runs auto-processing (§6.3). */
    public function updatePhotoOptions(UpdatePhotoOptionsRequest $request, OrderItem $item, CurrentShop $current): RedirectResponse
    {
        abort_unless($item->isPhoto(), 422);
        $data = $request->validated();
        abort_unless($current->get()->photoPresets()->whereKey($data['preset_id'])->exists(), 422);

        $presetChanged = (int) $data['preset_id'] !== $item->photo_preset_id;

        // A saved final photo has no source image to re-crop from (§8.11).
        if ($presetChanged && $item->saved_photo_id && ! $item->straightened_path && ! $item->original_path) {
            throw ValidationException::withMessages(['preset_id' => __('orders.errors.needs_new_photo')]);
        }

        abort_if($item->isCombinedSheet(), 422);
        $item->fill(['photo_preset_id' => $data['preset_id'], 'copies' => $data['copies'], 'paper' => $data['paper']])->save();
        $item->load('photoPreset');

        if ($presetChanged || ! $item->final_image_path) {
            // The dashboard Photo Engine picks this up and re-crops for the new size.
            $this->files->delete($item->final_image_path, $item->print_path);
            $item->forceFill([
                'final_image_path' => null, 'print_path' => null, 'digital_path' => null, 'photo_params' => null,
                'processing_status' => $item->straightened_path || $item->original_path ? ProcessingStatus::AutoPending : ProcessingStatus::Error,
            ])->save();
        } else {
            $this->photos->buildOutputs($item);
        }

        $this->afterChange($item);

        return back();
    }

    /** Editor "save" / "save & print" (§6.3). */
    public function savePhoto(SavePhotoRequest $request, OrderItem $item): RedirectResponse
    {
        abort_unless($item->isPhoto(), 422);
        $this->storeSubmission($request, $item, edited: true);

        if ($request->boolean('print') && $item->processing_status === ProcessingStatus::Ready) {
            $this->printing->queue($item, $request->user());
        }

        return back();
    }

    /** Result of the dashboard fallback processing for auto_pending items (§6.2). */
    public function autoResult(SavePhotoRequest $request, OrderItem $item): RedirectResponse
    {
        abort_unless($item->isPhoto(), 422);

        if ($request->boolean('failed')) {
            $item->forceFill(['processing_status' => ProcessingStatus::AutoFailed])->save();
            $this->afterChange($item);

            return back();
        }

        $this->storeSubmission($request, $item, edited: false);

        return back();
    }

    public function file(Request $request, OrderItem $item, string $kind): StreamedResponse
    {
        $this->authorize('view', $item);

        $path = match ($kind) {
            'thumb' => $item->thumbnail_path,
            'original' => $item->original_path,
            'straightened' => $item->straightened_path,
            'mask' => $item->edited_mask_path ?? $item->mask_path,
            'final' => $item->final_image_path,
            'print' => $item->print_path,
            'digital' => $item->digital_path,
            default => null,
        };

        abort_unless($path && $this->files->exists($path), 404);

        $name = match ($kind) {
            'print' => pathinfo((string) $item->original_name, PATHINFO_FILENAME).'.pdf',
            'original' => $item->original_name,
            default => "token{$item->order->token_no}-{$item->id}-{$kind}.".pathinfo($path, PATHINFO_EXTENSION),
        };

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return $this->files->disk()->response($path, $name, [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ], $disposition);
    }

    private function storeSubmission(SavePhotoRequest $request, OrderItem $item, bool $edited): void
    {
        $dir = $this->files->orderDir($item->shop_id, $item->order_id);
        $store = fn (string $key, string $ext) => $request->hasFile($key)
            ? $request->file($key)->storeAs($dir, basename($this->files->newPath($dir, $ext)), 'local')
            : null;

        // The dashboard engine sends its own straightened image when it worked from an
        // unprocessed upload (HEIC/WebP, or a fallback JPEG with EXIF rotation / > 2400 px):
        // the crop box refers to that image, so it replaces the stored one.
        if ($straightened = $store('straightened', 'jpg')) {
            if ($item->straightened_path && $item->straightened_path !== $item->original_path) {
                $this->files->delete($item->straightened_path);
            }
            $item->forceFill(['straightened_path' => $straightened])->save();
        }

        $params = json_decode((string) $request->input('photo_params'), true);
        if (is_array($params)) {
            $params['processed_on'] = 'dashboard';
        }

        $submission = [
            'final' => $store('final', 'jpg'),
            'mask' => $store('mask', 'png'),
            'params' => $params,
            'edited' => $edited,
        ];

        if ($request->has('warnings')) {
            $submission['warnings'] = json_decode((string) $request->input('warnings'), true) ?: [];
        }

        $this->photos->apply($item, $submission, $request->user());

        if ($edited && $item->processing_status !== ProcessingStatus::Ready) {
            // An editor save that fails validation is a real error, not a silent fallback.
            $item->forceFill(['processing_status' => ProcessingStatus::AutoFailed])->save();
        }

        $this->afterChange($item);
    }

    /** Word → PDF again through the agent, e.g. after the agent was offline (§7.2). */
    public function convert(OrderItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        abort_unless($item->isWord() && $item->original_path, 422);

        PrintJob::query()->where('order_item_id', $item->id)->where('type', PrintJobType::Convert)
            ->whereIn('status', [PrintJobStatus::Queued, PrintJobStatus::Failed])->delete();
        PrintJob::create([
            'shop_id' => $item->shop_id,
            'order_item_id' => $item->id,
            'type' => PrintJobType::Convert,
            'status' => PrintJobStatus::Queued,
        ]);
        $item->forceFill(['processing_status' => ProcessingStatus::Processing, 'processing_error' => null])->save();
        $this->afterChange($item);

        return back();
    }

    private function afterChange(OrderItem $item): void
    {
        // A photo on a shared sheet: the sheet is made again with the new photo / copies.
        if ($item->combined_into_id && ($sheet = $item->combinedInto) && $sheet->isCombinedSheet()) {
            app(DerivedItems::class)->rebuildSheet($sheet);
        }

        $order = $item->order;
        $order->unsetRelation('items');
        $this->pricing->priceOrder($order);
        $this->printing->refreshOrderStatus($order);
        app(CreditLedger::class)->syncOrder($order);
        $this->signals->bumpOrder($order);
    }
}
