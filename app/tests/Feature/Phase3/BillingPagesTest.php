<?php

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    fakeStorage();
    Notification::fake();
    [$this->shop, $this->owner] = makeShop();
});

test('the public pricing page shows visible plans with prices from PlanPricing', function () {
    $this->get(route('pricing'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Pricing')
        ->has('plans', 3)
        ->where('plans.1.slug', 'pro')
        ->where('plans.1.monthly', 59900)
        ->where('plans.1.yearly', 575000)
        ->where('plans.1.savings_percent', 20)
        ->where('referralCode', null));
});

test('a referral link is remembered and shown on pricing and register', function () {
    $this->get(route('referral.link', strtolower($this->shop->referral_code)))->assertRedirect(route('pricing'));

    $this->get(route('pricing'))->assertInertia(fn (Assert $p) => $p->where('referralCode', $this->shop->referral_code));
    $this->get(route('register'))->assertInertia(fn (Assert $p) => $p->where('referralCode', $this->shop->referral_code));
});

test('the owner billing page has plans, usage, payment numbers and the referral link', function () {
    Setting::put('manual_bkash_number', '01711111111');
    quickOrder($this->shop);

    $this->actingAs($this->owner)->get(route('billing'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/Billing')
        ->where('canManage', true)
        ->where('summary.status', 'trialing')
        ->where('summary.usage.orders', 1)
        ->where('manual.bkash', '01711111111')
        ->where('referral.code', $this->shop->referral_code)
        ->has('plans'));
});

test('staff see the billing page read-only', function () {
    $staff = User::factory()->create();
    $this->shop->users()->attach($staff->id, ['role' => 'staff']);

    $this->actingAs($staff)->withSession(['current_shop_id' => $this->shop->id])
        ->get(route('billing'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('canManage', false));
});

test('the billing banner is shared on dashboard pages', function () {
    $this->travel(10)->days(); // 14-day trial → 4 days left

    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $p) => $p->where('billing.banner', 'trial_ending')->where('billing.is_trial', true));
});
