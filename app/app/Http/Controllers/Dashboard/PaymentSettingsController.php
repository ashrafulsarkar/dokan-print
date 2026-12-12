<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\BkashSettingsRequest;
use App\Models\Shop;
use App\Models\ShopBkashSetting;
use App\Services\Payments\BkashCheckout;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Customer bKash settings (§17 ফেজ ৪). Owner only; saving needs the online_payment feature. */
class PaymentSettingsController extends Controller
{
    public function __construct(private CurrentShop $current) {}

    public function edit(): Response
    {
        $shop = $this->shop();
        $bkash = ShopBkashSetting::query()->first();

        return Inertia::render('shop/Payments', [
            'allowed' => $shop->plan()->allows('online_payment'),
            'bkash' => [
                'number' => $bkash?->number,
                'number_type' => $bkash?->number_type ?? 'personal',
                'sandbox' => (bool) $bkash?->sandbox,
                'has_checkout' => (bool) $bkash?->hasCheckout(),
                // Never the secrets themselves; the last four of the key to recognise it.
                'app_key_hint' => $bkash?->app_key ? '••••'.substr($bkash->app_key, -4) : null,
            ],
        ]);
    }

    public function update(BkashSettingsRequest $request, BkashCheckout $checkout): RedirectResponse
    {
        $shop = $this->shop();
        $data = $request->validated();
        $bkash = ShopBkashSetting::query()->firstOrNew(['shop_id' => $shop->id]);

        $bkash->fill([
            'number' => $data['number'] ?? null,
            'number_type' => $data['number_type'],
            'sandbox' => (bool) ($data['sandbox'] ?? false),
        ]);

        if ($data['clear_checkout'] ?? false) {
            $bkash->fill(['app_key' => null, 'app_secret' => null, 'username' => null, 'password' => null]);
        } else {
            foreach (['app_key', 'app_secret', 'username', 'password'] as $field) {
                if (filled($data[$field] ?? null)) {
                    $bkash->{$field} = trim($data[$field]);
                }
            }
        }

        $bkash->save();
        $checkout->forgetToken($bkash);

        return back()->with('success', __('ui.payments.saved'));
    }

    private function shop(): Shop
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);

        return $shop;
    }
}
