<?php

namespace App\Http\Middleware;

use App\Services\Billing\Entitlements;
use App\Support\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * After the grace period the dashboard only opens the billing page (§10.1) and support. Switching
 * shops and the account pages stay reachable.
 */
class EnsureSubscriptionActive
{
    /** Route names (prefixes) that stay open when the subscription has expired. */
    public const OPEN = ['billing', 'support', 'shops.switch', 'onboarding.'];

    public function __construct(private CurrentShop $current, private Entitlements $entitlements) {}

    public function handle(Request $request, Closure $next): Response
    {
        $shop = $this->current->get();
        $name = (string) $request->route()?->getName();

        if (! $shop || ! $this->entitlements->isLocked($shop) || $this->isOpen($name)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(402, __('billing.locked'));
        }

        Inertia::flash('toast', ['type' => 'warning', 'message' => __('billing.locked')]);

        return redirect()->route('billing');
    }

    private function isOpen(string $name): bool
    {
        foreach (self::OPEN as $prefix) {
            if ($name === $prefix || str_starts_with($name, rtrim($prefix, '.').'.')) {
                return true;
            }
        }

        return false;
    }
}
