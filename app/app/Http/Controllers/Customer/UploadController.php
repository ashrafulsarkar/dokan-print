<?php

namespace App\Http\Controllers\Customer;

use App\Actions\FinalizeUpload;
use App\Enums\UploadKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\UploadChunkRequest;
use App\Models\Shop;
use App\Models\Upload;
use App\Services\Billing\OrderUsage;
use App\Services\Uploads\ChunkedUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** POST /s/{slug}/uploads — one 2 MB chunk per request (§13.2). */
class UploadController extends Controller
{
    public function store(UploadChunkRequest $request, Shop $shop, ChunkedUploadService $uploads, FinalizeUpload $finalize): JsonResponse
    {
        abort_unless(app(OrderUsage::class)->acceptsOrders($shop), 403, __('billing.refusal.'.(app(OrderUsage::class)->refusal($shop) ?? 'suspended')));

        $upload = $this->resolveUpload($request, $shop, $uploads);

        $complete = $uploads->receive($upload, (int) $request->integer('chunk_index'), $request->file('chunk'));

        if ($complete && ! $upload->completed_at) {
            $upload = $finalize->handle($upload, $request->only(['mask', 'final', 'thumb', 'photo_params', 'warnings', 'page_count']));
        }

        return response()->json([
            'upload_id' => $upload->id,
            'received' => $upload->received_chunks,
            'complete' => $complete,
            'page_count' => $upload->meta('page_count'),
        ]);
    }

    /**
     * Replace the processed photo after the customer picked another size (the browser
     * re-renders from its cached face data, so only the small final JPEG is re-sent).
     */
    public function photo(Request $request, Shop $shop, Upload $upload): JsonResponse
    {
        abort_unless($upload->shop_id === $shop->id && $upload->completed_at && ! $upload->order_item_id, 404);
        abort_unless($upload->kind === UploadKind::Photo, 422);

        $request->validate([
            'final' => ['required', 'file', 'max:6144'],
            'photo_params' => ['required', 'string', 'max:20000'],
            'warnings' => ['nullable', 'string', 'max:2000'],
        ]);

        $meta = $upload->meta ?? [];
        $meta['final_path'] = $request->file('final')->storeAs("uploads/{$upload->id}", 'final.jpg', 'local');
        $meta['photo_params'] = json_decode($request->input('photo_params'), true);
        $meta['warnings'] = json_decode((string) $request->input('warnings', '[]'), true) ?: ($meta['warnings'] ?? []);
        $meta['processed'] = is_array($meta['photo_params']);
        $upload->forceFill(['meta' => $meta])->save();

        return response()->json(['upload_id' => $upload->id]);
    }

    private function resolveUpload(Request $request, Shop $shop, ChunkedUploadService $uploads): Upload
    {
        if ($id = $request->input('upload_id')) {
            return Upload::query()->where('shop_id', $shop->id)->whereNull('order_item_id')->findOrFail($id);
        }

        // §15: at most 20 new uploads per IP per minute.
        $key = 'uploads:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 20), 429);
        RateLimiter::hit($key, 60);

        $kind = UploadKind::from($request->input('kind'));
        $accepts = $kind === UploadKind::Photo ? $shop->setting('accept_photos') : $shop->setting('accept_documents');
        abort_unless($accepts, 422);

        return $uploads->start(
            $shop,
            $kind,
            (string) $request->input('name'),
            (int) $request->integer('size'),
            (int) $request->integer('total_chunks'),
            'web',
            $request->ip(),
        );
    }
}
