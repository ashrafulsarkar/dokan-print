<?php

namespace App\Http\Middleware;

use App\Services\Billing\Entitlements;
use App\Support\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * `feature:nid_tool` on a route: the current shop's plan must include it (§10.2–10.3).
 * Pages send the owner to billing with a note; actions go back with a toast.
 */
class RequireFeature
{
    public function __construct(private CurrentShop $current, private Entitlements $entitlements) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $shop = $this->current->get();

        if (! $shop || $this->entitlements->allows($shop, $feature)) {
            return $next($request);
        }

        $message = __('billing.feature_locked', ['feature' => __('billing.features.'.$feature)]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, $message);
        }

        Inertia::flash('toast', ['type' => 'warning', 'message' => $message]);

        return $request->isMethod('GET') ? redirect()->route('billing') : back();
    }
}
