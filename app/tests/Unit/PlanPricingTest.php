<?php

use App\Models\Plan;
use App\Models\Setting;
use App\Services\Billing\PlanPricing;

beforeEach(function () {
    seedCatalog();
    $this->pricing = app(PlanPricing::class);
});

test('yearly price is 12 months less 20% rounded to the nearest 10 taka (§10.2)', function (string $slug, int $yearly) {
    expect($this->pricing->yearlyPrice(Plan::where('slug', $slug)->first()))->toBe($yearly);
})->with([
    ['starter', 287000],
    ['pro', 575000],
    ['business', 959000],
]);

test('effective monthly on yearly is shown in whole taka', function () {
    expect($this->pricing->effectiveMonthlyOnYearly(Plan::where('slug', 'pro')->first()))->toBe(47900);
});

test('a plan discount overrides the global default', function () {
    $plan = Plan::where('slug', 'pro')->first();
    $plan->update(['yearly_discount_percent' => 10]);

    // 599 × 12 × 0.9 = ৳6,469.20 → nearest ৳10 = ৳6,470
    expect($this->pricing->yearlyPrice($plan))->toBe(647000);
});

test('a yearly override wins and savings still reflect the real saving', function () {
    $plan = Plan::where('slug', 'starter')->first();
    $plan->update(['yearly_price_override' => 300000]);

    expect($this->pricing->yearlyPrice($plan))->toBe(300000)
        ->and($this->pricing->savingsPercent($plan))->toBe(16); // 1 - 3000/3588
});

test('global discount and rounding settings are respected', function () {
    $plan = Plan::where('slug', 'starter')->first();

    Setting::put('default_yearly_discount_percent', 25);
    Setting::put('price_rounding', 'nearest_1');
    expect($this->pricing->yearlyPrice($plan))->toBe(269100); // 2691.0

    Setting::put('default_yearly_discount_percent', 17);
    Setting::put('price_rounding', 'none');
    expect($this->pricing->yearlyPrice($plan))->toBe((int) round(29900 * 12 * 0.83));

    Setting::put('price_rounding', 'nearest_10');
    expect($this->pricing->yearlyPrice($plan) % 1000)->toBe(0);
});

test('savings badge percent comes from the data, not the code', function () {
    expect($this->pricing->savingsPercent(Plan::where('slug', 'pro')->first()))->toBe(20);
});
