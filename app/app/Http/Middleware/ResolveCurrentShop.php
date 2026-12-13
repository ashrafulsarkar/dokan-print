<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use App\Support\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard requests act for the shop chosen in the session (§4: a user can belong to
 * several shops and switch from the top menu). Users without a shop are sent to set one up.
 * Super admins have no shop dashboard: they are sent to /admin.
 */
class ResolveCurrentShop
{
    public function __construct(private CurrentShop $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user->is_super_admin) {
            return redirect()->route('admin.dashboard');
        }

        $shops = $user->shops()->orderBy('shops.id')->get();

        if ($shops->isEmpty()) {
            return redirect()->route('onboarding.shop');
        }

        /** @var Shop $shop */
        $shop = $shops->firstWhere('id', (int) $request->session()->get('current_shop_id')) ?? $shops->first();
        $request->session()->put('current_shop_id', $shop->id);
        $this->current->set($shop);

        return $next($request);
    }
}
