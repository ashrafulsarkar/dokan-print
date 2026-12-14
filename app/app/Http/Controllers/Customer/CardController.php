<?php

namespace App\Http\Controllers\Customer;

use App\Enums\OrderSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\CardRequest;
use App\Models\Shop;
use App\Services\Billing\OrderUsage;
use App\Services\Cards\CardOrders;
use App\Services\Counters;
use App\Support\Branding;
use App\Support\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * NID / card copy from the customer's phone: the customer photographs both sides and sets
 * the corners; the phone straightens them (no OpenCV download); the shop gets a
 * ready-to-print A4 page.
 */
class CardController extends Controller
{
    public function show(Shop $shop, OrderUsage $usage, Counters $counters): Response
    {
        abort_unless(self::accepts($shop), 404);

        return Inertia::render('customer/Card', [
            'shop' => [
                'name' => $shop->name,
                'slug' => $shop->slug,
                'brand' => Branding::for($shop),
                'accepting' => $usage->acceptsOrders($shop),
                'phone_required' => (bool) $shop->setting('phone_required'),
            ],
            'counters' => $counters->active($shop)->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'counterId' => $counters->resolve($shop, request()->query('counter')),
            'turnstileSiteKey' => config('dokanprint.turnstile.site_key'),
        ]);
    }

    public function store(CardRequest $request, Shop $shop, CardOrders $orders, OrderUsage $usage, Turnstile $turnstile): JsonResponse
    {
        abort_unless(self::accepts($shop), 404);
        $usage->ensureCanCreate($shop);

        if ($shop->setting('phone_required') && ! $request->validated('phone')) {
            throw ValidationException::withMessages(['phone' => __('validation.required', ['attribute' => __('upload.phone')])]);
        }

        $key = 'orders:shop:'.$shop->id;
        abort_if(RateLimiter::tooManyAttempts($key, 60), 429);
        RateLimiter::hit($key, 60);

        if (! $turnstile->verify($request->input('turnstile_token'), $request->ip())) {
            throw ValidationException::withMessages(['turnstile' => __('upload.robot')]);
        }

        $order = $orders->create($shop, $request->safe()->except(['print_now']), $request->file('front'), $request->file('back'), OrderSource::Web);

        return response()->json([
            'public_id' => $order->public_id,
            'token_no' => $order->token_no,
            'status_url' => $order->statusUrl(),
        ]);
    }

    /** Card copies need the plan's card tool, and the shop must take documents and cards. */
    public static function accepts(Shop $shop): bool
    {
        return ! $shop->isSuspended()
            && $shop->setting('accept_card')
            && $shop->setting('accept_documents')
            && $shop->plan()->allows('nid_tool');
    }
}
