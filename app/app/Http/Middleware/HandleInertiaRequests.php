<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Services\Billing\BillingSummary;
use App\Services\Support\SupportDesk;
use App\Support\Channels;
use App\Support\CurrentShop;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $shop = app(CurrentShop::class)->get();
        $user = $request->user();
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => $locale,
            // UI strings live in lang/{bn,en}/ui.php; sent once per locale and cached client-side.
            'translations' => Inertia::once(fn () => ['locale' => $locale, 'messages' => trans('ui')])->as("translations-{$locale}"),
            'auth' => [
                // Only what the pages use; not the whole row (phone, two-factor dates, …).
                'user' => $user?->only(['id', 'name', 'email', 'email_verified_at', 'is_super_admin', 'created_at', 'updated_at']),
            ],
            'shop' => $shop && $user ? [
                'id' => $shop->id,
                'name' => $shop->name,
                'slug' => $shop->slug,
                'is_open' => $shop->is_open,
                'role' => $shop->roleOf($user)?->value,
                'upload_url' => $shop->uploadUrl(),
            ] : null,
            // Plan, status, usage and features for banners and locked buttons (§10).
            'billing' => $shop && $user ? fn () => app(BillingSummary::class)->forShop($shop) : null,
            // Super admin acting as a shop owner (§11.4): red banner with a way back.
            'impersonating' => fn () => $request->hasSession() && $request->session()->has('impersonator_id'),
            'announcement' => fn () => $user ? Setting::get('announcement') : null,
            'shops' => $user ? fn () => $user->shops()->get(['shops.id', 'shops.name'])->map->only(['id', 'name']) : [],
            'flash' => [
                'pairing' => fn () => $request->session()->get('pairing'),
            ],
            // Tickets waiting for this person, for the number on the support button.
            'supportWaiting' => fn () => $user ? app(SupportDesk::class)->waiting($user, $shop) : 0,
            // Telegram, WhatsApp and SMS: shown only while their key or token is set.
            'channels' => fn () => Channels::enabled(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
