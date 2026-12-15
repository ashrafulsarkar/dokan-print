<?php

namespace App\Http\Controllers\Customer;

use App\Actions\CreateOrder;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreOrderRequest;
use App\Models\Order;
use App\Models\Shop;
use App\Services\Billing\OrderUsage;
use App\Services\Channels\Sms\SmsService;
use App\Services\Counters;
use App\Services\Payments\CustomerPayments;
use App\Services\Photos\SavedPhotoService;
use App\Services\Printing\PrintPricing;
use App\Services\SignalService;
use App\Support\Branding;
use App\Support\CurrentShop;
use App\Support\Money;
use App\Support\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Customer order creation and the public status page (§5.3, §5.4). */
class OrderController extends Controller
{
    public function store(StoreOrderRequest $request, Shop $shop, CreateOrder $create, Turnstile $turnstile, PrintPricing $pricing, SmsService $sms, Counters $counters): JsonResponse
    {
        abort_if($shop->isSuspended(), 403);
        // Expired subscription or full monthly allowance: a clear message, not a crash (§10.3).
        app(OrderUsage::class)->ensureCanCreate($shop);

        // §15: at most 60 orders per shop per minute.
        $key = 'orders:shop:'.$shop->id;
        abort_if(RateLimiter::tooManyAttempts($key, 60), 429);
        RateLimiter::hit($key, 60);

        if (! $turnstile->verify($request->input('turnstile_token'), $request->ip())) {
            throw ValidationException::withMessages(['turnstile' => __('upload.robot')]);
        }

        // Counter (Phase 5): only one of the shop's active counters, else none.
        $order = $create->handle($shop, ['counter_id' => $counters->resolve($shop, $request->validated('counter_id'))] + $request->validated());

        // "রেডি হলে SMS দিন" (Phase 5): only while the shop's monthly allowance lasts.
        if ($request->boolean('sms') && $order->customer_phone && $sms->available($shop)) {
            $order->forceFill(['notify_channel' => 'sms', 'notify_to' => $order->customer_phone])->save();
        }
        $order->load('items.photoPreset', 'shop');
        $known = $pricing->isKnown($order) && $order->total > 0;

        return response()->json([
            'public_id' => $order->public_id,
            'token_no' => $order->token_no,
            'status_url' => $order->statusUrl(),
            'estimate' => $known ? Money::short($order->total) : null,
        ]);
    }

    public function show(string $publicId, SignalService $signals): Response
    {
        $order = $this->find($publicId);

        return Inertia::render('customer/Status', [
            'order' => $this->statusPayload($order, $signals),
            'shop' => ['name' => $order->shop->name, 'slug' => $order->shop->slug, 'phone' => $order->shop->phone, 'brand' => Branding::for($order->shop)],
            'limits' => ['chunk_bytes' => (int) config('dokanprint.chunk_bytes')],
            'paid_flash' => request()->has('paid') ? request()->boolean('paid') : null,
        ]);
    }

    public function status(string $publicId, SignalService $signals): JsonResponse
    {
        return response()->json($this->statusPayload($this->find($publicId), $signals));
    }

    /** New photos after the shop reported a problem — same order and token (§5.4). */
    public function addItems(Request $request, string $publicId, CreateOrder $create, SignalService $signals): JsonResponse
    {
        $order = $this->find($publicId);
        abort_unless($order->status === OrderStatus::NeedsCustomer, 422);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.upload_id' => ['required', 'string', 'size:26', 'distinct'],
        ]);

        $order->forceFill(['status' => OrderStatus::Processing])->save();
        $order = $create->addItems($order, $data['items']);

        return response()->json($this->statusPayload($order, $signals));
    }

    /** "আবার প্রিন্ট করুন" from the same phone (§5.5): a new order from the kept photos. */
    public function reprint(Request $request, string $publicId, SavedPhotoService $saved): JsonResponse
    {
        $order = $this->find($publicId);
        $data = $request->validate(['copies' => ['required', 'integer', 'min:1', 'max:100']]);

        $key = 'orders:shop:'.$order->shop_id;
        abort_if(RateLimiter::tooManyAttempts($key, 60), 429);
        RateLimiter::hit($key, 60);

        $photos = $saved->forOrder($order);
        abort_if($photos->isEmpty(), 404);

        $copies = $photos->mapWithKeys(fn ($p) => [$p->id => (int) $data['copies']])->all();
        $new = $saved->reprint($order->shop, $photos, $copies, null, $order->customer_phone);

        return response()->json([
            'public_id' => $new->public_id,
            'token_no' => $new->token_no,
            'status_url' => $new->statusUrl(),
        ]);
    }

    /** "আমার ছবি মুছে দিন" — deleted at once (§5.5, §15). */
    public function forgetPhotos(string $publicId, SavedPhotoService $saved, SignalService $signals): JsonResponse
    {
        $order = $this->find($publicId);
        $saved->forgetOrder($order);

        return response()->json($this->statusPayload($order->refresh(), $signals));
    }

    private function find(string $publicId): Order
    {
        $order = Order::withoutGlobalScopes()->with('shop')->where('public_id', $publicId)->firstOrFail();
        app(CurrentShop::class)->set($order->shop);

        return $order;
    }

    private function statusPayload(Order $order, SignalService $signals): array
    {
        return [
            'public_id' => $order->public_id,
            'token_no' => $order->token_no,
            'token_date' => $order->token_date->toDateString(),
            'stage' => $order->status->customerStage(),
            // Handed over or cancelled: the phone takes the token off its list.
            'done' => ! in_array($order->status, OrderStatus::open(), true),
            'problem_message' => $order->status === OrderStatus::NeedsCustomer ? $order->problem_message : null,
            'cancel_reason' => $order->status === OrderStatus::Cancelled ? $order->cancel_reason : null,
            'total' => $order->total > 0 ? Money::short($order->total) : null,
            'item_count' => $order->items()->count(),
            'signal_url' => $signals->url($order),
            'signal_version' => $signals->current($order),
            'created_at' => $order->created_at->toIso8601String(),
            'kept_photos' => $order->keep_photos ? $this->keptPhotos($order) : null,
            'payment' => app(CustomerPayments::class)->options($order),
        ];
    }

    /** What the status page needs for "আবার প্রিন্ট" / "আমার ছবি মুছে দিন". */
    private function keptPhotos(Order $order): array
    {
        $photos = app(SavedPhotoService::class)->forOrder($order)->load('photoPreset');

        return [
            'count' => $photos->count(),
            // Until the shop has printed, nothing is kept yet — but the customer may still withdraw.
            'pending' => $photos->isEmpty() && ! in_array($order->status, [OrderStatus::Ready, OrderStatus::Delivered, OrderStatus::Cancelled], true),
            'default_copies' => (int) ($photos->first()?->photoPreset?->default_copies ?? 4),
            'expires_at' => $photos->min('expires_at')?->toIso8601String(),
        ];
    }
}
