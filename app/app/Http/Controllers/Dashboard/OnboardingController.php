<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Shops\CreateShop;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PricingController;
use App\Models\Plan;
use App\Models\Shop;
use App\Support\Areas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Shop registration after the owner signs up (phase 1: "দোকান রেজিস্ট্রেশন"). */
class OnboardingController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        // Super admins run the platform; they do not open a shop.
        if ($request->user()->is_super_admin) {
            return redirect()->route('admin.dashboard');
        }

        if ($request->user()->shops()->exists() && ! $request->boolean('new')) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('shop/Onboarding', [
            'districts' => collect(Areas::districts())->map(fn ($d, $slug) => ['slug' => $slug, 'name' => $d[app()->getLocale()] ?? $d['en']])->sortBy('name')->values(),
        ]);
    }

    public function store(Request $request, CreateShop $create): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['nullable', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::notIn(CreateShop::RESERVED),
                // Also another shop's old link: its printed QR codes must keep reaching that shop.
                fn ($attr, $value, $fail) => Shop::slugTaken((string) $value) ? $fail(__('validation.unique', ['attribute' => __('validation.attributes.slug')])) : null],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', Rule::in(array_keys(Areas::districts()))],
            'upazila' => ['nullable', 'string', 'max:60'],
        ]);

        // Plan picked on the pricing page, referral link followed before signing in (§10).
        $data['plan'] = $request->session()->pull('signup_plan');
        $data['referral_code'] = PricingController::referralCode($request);

        $shop = $create->handle($request->user(), $data);
        $request->session()->put('current_shop_id', $shop->id);

        if (! $shop->subscriptions()->exists() && Plan::query()->where('is_active', true)->exists()) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('billing.trial_used')]);

            return redirect()->route('billing');
        }

        return redirect()->route('dashboard');
    }

    public function switch(Request $request, int $shop): RedirectResponse
    {
        abort_unless($request->user()->belongsToShop($shop), 403);
        $request->session()->put('current_shop_id', $shop);

        return redirect()->route('dashboard');
    }
}
