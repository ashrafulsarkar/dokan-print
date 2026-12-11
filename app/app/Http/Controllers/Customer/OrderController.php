<?php

namespace App\Http\Controllers\Customer;

use App\Actions\CreateOrder;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreOrderRequest;
use App\Models\Order;
use App\Models\Shop;
use App\Services\Printing\PrintPricing;
use App\Services\SignalService;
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
    public function store(StoreOrderRequest $request, Shop $shop, CreateOrder $create, Turnstile $turnstile, PrintPricing $pricing): JsonResponse
    {
        abort_if($shop->isSuspended(), 403);

        // §15: at most 60 orders per shop per minute.
        $key = 'orders:shop:'.$shop->id;
        abort_if(RateLimiter::tooManyAttempts($key, 60), 429);
        RateLimiter::hit($key, 60);

        if (! $turnstile->verify($request->input('turnstile_token'), $request->ip())) {
            throw ValidationException::withMessages(['turnstile' => __('upload.robot')]);
        }

        $order = $create->handle($shop, $request->validated());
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
            'shop' => ['name' => $order->shop->name, 'slug' => $order->shop->slug, 'phone' => $order->shop->phone],
            'limits' => ['chunk_bytes' => (int) config('dokanprint.chunk_bytes')],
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
            'problem_message' => $order->status === OrderStatus::NeedsCustomer ? $order->problem_message : null,
            'cancel_reason' => $order->status === OrderStatus::Cancelled ? $order->cancel_reason : null,
            'total' => $order->total > 0 ? Money::short($order->total) : null,
            'item_count' => $order->items()->count(),
            'signal_url' => $signals->url($order),
            'signal_version' => $signals->current($order),
            'created_at' => $order->created_at->toIso8601String(),
        ];
    }
}
