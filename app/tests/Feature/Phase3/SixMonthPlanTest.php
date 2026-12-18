<?php

use App\Enums\BillingCycle;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\CheckoutService;
use App\Services\Billing\PlanPricing;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Six months paid at once, 10% off by default (admin setting), next to monthly and yearly.
*/

beforeEach(function () {
    fakeStorage();
    Notification::fake();
    [$this->shop, $this->owner] = makeShop();
    $this->pro = Plan::query()->where('slug', 'pro')->first();
    $this->pricing = app(PlanPricing::class);
});

test('six months cost 6 months less 10%, rounded to the nearest 10 taka', function (string $slug, int $price, int $perMonth) {
    $plan = Plan::query()->where('slug', $slug)->first();

    expect($this->pricing->sixMonthPrice($plan))->toBe($price)
        ->and($this->pricing->priceFor($plan, BillingCycle::SixMonths))->toBe($price)
        ->and($this->pricing->effectiveMonthly($plan, BillingCycle::SixMonths))->toBe($perMonth)
        ->and($this->pricing->savingsPercent($plan, BillingCycle::SixMonths))->toBe(10);
})->with([
    ['starter', 161000, 26800], // 299 × 6 × 0.9 = 1614.6 → 1610
    ['pro', 323000, 53800],     // 599 × 6 × 0.9 = 3234.6 → 3230
    ['business', 539000, 89800],
]);

test('the admin can change the six-month discount', function () {
    Setting::put('default_six_month_discount_percent', 15);

    // 599 × 6 × 0.85 = 3054.9 → 3050
    expect($this->pricing->sixMonthPrice($this->pro))->toBe(305000);
});

test('the pricing page and the billing page offer six months', function () {
    $this->get(route('pricing'))->assertInertia(fn (Assert $page) => $page
        ->where('plans.1.six_months', 323000)
        ->where('plans.1.six_months_savings_percent', 10)
        ->has('plans.1.six_months_display')
        ->has('plans.1.six_months_per_month_display'));

    $this->actingAs($this->owner)->get(route('billing'))->assertInertia(fn (Assert $page) => $page
        ->where('plans.1.six_months', 323000));
});

test('a paid six-month cycle adds six months and carries the right price', function () {
    $this->actingAs($this->owner)
        ->getJson(route('billing.quote', ['plan_id' => $this->pro->id, 'cycle' => 'six_months']))
        ->assertOk()->assertJsonPath('total_paisa', 323000);

    $trialEnd = $this->shop->subscription->endsAt();
    $this->actingAs($this->owner)->post(route('billing.manual'), [
        'plan_id' => $this->pro->id, 'cycle' => 'six_months', 'gateway' => 'manual_bkash',
        'transaction_id' => 'SIX123456', 'sender_number' => '01811111111',
    ])->assertSessionHasNoErrors();

    $payment = Payment::withoutGlobalScopes()->sole();
    expect($payment->billing_cycle)->toBe(BillingCycle::SixMonths)->and($payment->amount)->toBe(323000);

    app(CheckoutService::class)->approve($payment, User::factory()->create(['is_super_admin' => true]));

    $sub = $this->shop->fresh()->subscription;
    expect($sub->billing_cycle)->toBe(BillingCycle::SixMonths)
        ->and($sub->price_paid)->toBe(323000)
        // Six months from now, plus the trial days that were left (not trial end + six months:
        // those differ by a day when the months in between have different lengths).
        ->and($sub->current_period_end->diffInMinutes(now()->addMonthsNoOverflow(6)->addSeconds((int) now()->diffInSeconds($trialEnd)), true))->toBeLessThan(5);
});

test('a plan can have its own six-month discount or a fixed six-month price', function () {
    $this->pro->update(['six_month_discount_percent' => 20]);
    expect($this->pricing->sixMonthPrice($this->pro->refresh()))->toBe(288000); // 599 × 6 × 0.8 = 2875.2 → 2880 (nearest 10 taka)

    $this->pro->update(['six_month_price_override' => 300000]);
    expect($this->pricing->sixMonthPrice($this->pro->refresh()))->toBe(300000);
});

test('the plan form saves and previews the six-month price', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);

    $this->actingAs($admin)->postJson(route('admin.plans.preview'), ['monthly_price' => 599, 'six_month_discount_percent' => 20])
        ->assertOk()->assertJson(['six_month_paisa' => 288000, 'six_month_savings_percent' => 20]);
    $this->actingAs($admin)->postJson(route('admin.plans.preview'), ['monthly_price' => 599, 'six_month_price_override' => 3000])
        ->assertOk()->assertJson(['six_month_paisa' => 300000]);
});

test('super admins land on the admin panel after signing in, others on the dashboard', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('admin.dashboard', absolute: false));

    auth()->logout();

    $this->post(route('login.store'), ['email' => $this->owner->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
});

test('super admins have no shop dashboard: shop pages and onboarding send them to /admin', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);

    $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
    $this->actingAs($admin)->get(route('onboarding.shop'))->assertRedirect(route('admin.dashboard'));
});
