<?php

namespace App\Http\Controllers\Customer;

use App\Enums\OrderSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\CvRequest;
use App\Models\Shop;
use App\Services\Billing\OrderUsage;
use App\Services\Counters;
use App\Services\Cv\CvOrders;
use App\Services\Cv\CvRenderer;
use App\Support\Branding;
use App\Support\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** The customer builds a CV on the phone and sends it to the shop to print (Phase 5). */
class CvController extends Controller
{
    public function show(Shop $shop, OrderUsage $usage, Counters $counters): InertiaResponse
    {
        abort_unless($this->accepts($shop), 404);

        return Inertia::render('customer/Cv', [
            'shop' => [
                'name' => $shop->name,
                'slug' => $shop->slug,
                'brand' => Branding::for($shop),
                'accepting' => $usage->acceptsOrders($shop),
            ],
            'counters' => $counters->active($shop)->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'turnstileSiteKey' => config('dokanprint.turnstile.site_key'),
        ]);
    }

    public function preview(CvRequest $request, Shop $shop, CvRenderer $renderer): Response
    {
        abort_unless($this->accepts($shop), 404);
        $cv = $request->validated('cv');

        return response($renderer->pdf($cv, $request->file('photo')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$renderer->filename($cv).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function store(CvRequest $request, Shop $shop, CvOrders $orders, OrderUsage $usage, Turnstile $turnstile): JsonResponse
    {
        abort_unless($this->accepts($shop), 404);
        $usage->ensureCanCreate($shop);

        $key = 'orders:shop:'.$shop->id;
        abort_if(RateLimiter::tooManyAttempts($key, 60), 429);
        RateLimiter::hit($key, 60);

        if (! $turnstile->verify($request->input('turnstile_token'), $request->ip())) {
            throw ValidationException::withMessages(['turnstile' => __('upload.robot')]);
        }

        $order = $orders->create($shop, $request->validated(), $request->file('photo'), OrderSource::Web);

        return response()->json([
            'public_id' => $order->public_id,
            'token_no' => $order->token_no,
            'status_url' => $order->statusUrl(),
        ]);
    }

    private function accepts(Shop $shop): bool
    {
        return ! $shop->isSuspended() && $shop->setting('accept_cv') && $shop->setting('accept_documents');
    }
}
