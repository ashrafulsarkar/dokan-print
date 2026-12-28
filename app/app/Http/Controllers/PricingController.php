<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Site\SiteController;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Shop;
use App\Services\Billing\PlanPricing;
use App\Support\Presenters\PlanPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Response;

/**
 * Public pricing page (§10.1: monthly/yearly toggle, saving badge from the database),
 * "start with this plan" and the shop referral link /r/{code} (§10.5).
 */
class PricingController extends Controller
{
    public const REFERRAL_COOKIE = 'dp_ref';

    public function index(Request $request): Response|HttpResponse
    {
        return SiteController::respond($request, 'pricing', 'Pricing', [
            ...$this->props(),
            'referralCode' => self::referralCode($request),
        ]);
    }

    /** @return array<string, mixed> */
    public function props(): array
    {
        $locale = app()->getLocale();
        $pricing = app(PlanPricing::class);

        return [
            ...SiteController::shared('pricing'),
            'plans' => Plan::query()->with('features')->where('is_active', true)->where('is_visible', true)
                ->orderBy('sort_order')->get()
                ->map(fn (Plan $p) => PlanPresenter::plan($p, $pricing, $locale)),
            'defaultDiscount' => (int) round((float) Setting::get('default_yearly_discount_percent')),
            'trialDays' => (int) Setting::get('trial_days'),
        ];
    }

    /** "এই প্ল্যানে শুরু করুন": remember the plan for the new shop's trial. */
    public function start(Request $request, string $plan): RedirectResponse
    {
        abort_unless(Plan::query()->where('slug', $plan)->where('is_active', true)->where('is_visible', true)->exists(), 404);
        $request->session()->put('signup_plan', $plan);

        return $request->user()
            ? redirect()->route('onboarding.shop', ['new' => $request->user()->shops()->exists() ? 1 : null])
            : redirect()->route('register');
    }

    public function referral(Request $request, string $code): RedirectResponse
    {
        $code = mb_strtoupper($code);

        if (Shop::query()->where('referral_code', $code)->exists()) {
            $request->session()->put('referral_code', $code);
            cookie()->queue(cookie(self::REFERRAL_COOKIE, $code, 60 * 24 * 30));
        }

        return redirect()->route('pricing');
    }

    public static function referralCode(Request $request): ?string
    {
        return $request->session()->get('referral_code') ?? $request->cookie(self::REFERRAL_COOKIE);
    }
}
