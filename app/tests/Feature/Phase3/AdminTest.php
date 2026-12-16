<?php

use App\Enums\BillingCycle;
use App\Enums\PaymentGatewayType;
use App\Enums\SubscriptionPaymentStatus;
use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\PhotoPreset;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\CheckoutService;
use App\Services\Billing\Entitlements;
use App\Services\Billing\OrderUsage;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    fakeStorage();
    Notification::fake();
    [$this->shop, $this->owner] = makeShop();
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    $this->pro = Plan::query()->where('slug', 'pro')->first();
});

test('the admin panel is invisible to everyone but super admins', function () {
    $this->actingAs($this->owner)->get(route('admin.dashboard'))->assertNotFound();
    $this->actingAs($this->owner)->post(route('admin.shops.extend', $this->shop), ['days' => 30])->assertNotFound();

    auth()->logout();
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
});

test('every admin page renders', function (string $route, string $component) {
    $this->actingAs($this->admin)->get(route($route))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
})->with([
    ['admin.dashboard', 'admin/Dashboard'],
    ['admin.plans', 'admin/Plans'],
    ['admin.settings', 'admin/Settings'],
    ['admin.coupons', 'admin/Coupons'],
    ['admin.shops', 'admin/Shops'],
    ['admin.payments', 'admin/Payments'],
    ['admin.referrals', 'admin/Referrals'],
    ['admin.system', 'admin/System'],
]);

test('pages with an audit trail render once there are entries', function () {
    $this->actingAs($this->admin)->post(route('admin.shops.extend', $this->shop), ['days' => 5]);
    $this->actingAs($this->admin)->post(route('admin.plans.archive', $this->pro));

    $this->actingAs($this->admin)->get(route('admin.shops.show', $this->shop))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('admin/ShopDetail')->where('audit.0.user.name', $this->admin->name));
    $this->actingAs($this->admin)->get(route('admin.plans'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('audit', 1));
    $this->actingAs($this->admin)->get(route('admin.system'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('audit', 2));
});

test('dashboard metrics count shops, revenue and today\'s orders', function () {
    $checkout = app(CheckoutService::class);
    $payment = $checkout->create($this->shop, $checkout->quote($this->shop, $this->pro, BillingCycle::Monthly), PaymentGatewayType::Admin);
    $checkout->complete($payment);
    quickOrder($this->shop);

    $this->actingAs($this->admin)->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('metrics.revenue_month', 59900)
            ->where('metrics.mrr', 59900)
            ->where('metrics.orders_today', 1)
            ->where('metrics.shops_active', 1));
});

test('plan edits are audited; the preview uses PlanPricing', function () {
    $data = [
        'slug' => 'pro',
        'name' => ['bn' => 'প্রো', 'en' => 'Pro'],
        'monthly_price' => 699,
        'yearly_discount_percent' => 20,
        'trial_days' => 14,
        'is_popular' => true,
        'is_visible' => true,
        'is_active' => true,
        'features' => ['devices' => 3] + collect(Entitlements::FEATURES)->mapWithKeys(fn ($f) => [$f => $this->pro->allows($f)])->all()
            + collect(Entitlements::LIMITS)->mapWithKeys(fn ($l) => [$l => $this->pro->limit($l)])->all()
            + ['reports' => 'full'],
    ];

    $this->actingAs($this->admin)->put(route('admin.plans.update', $this->pro), $data)->assertRedirect();

    expect($this->pro->fresh()->monthly_price)->toBe(69900)
        ->and($this->pro->fresh()->limit('devices'))->toBe(3);

    $log = AuditLog::query()->where('action', 'plan.updated')->firstOrFail();
    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->before['monthly_price'])->toBe(59900)
        ->and($log->after['monthly_price'])->toBe(69900);

    $this->actingAs($this->admin)->postJson(route('admin.plans.preview'), ['monthly_price' => 599, 'yearly_discount_percent' => 20])
        ->assertOk()->assertJson(['yearly_paisa' => 575000, 'savings_percent' => 20]);
    $this->actingAs($this->admin)->postJson(route('admin.plans.preview'), ['monthly_price' => 599, 'yearly_price_override' => 5000])
        ->assertOk()->assertJson(['yearly_paisa' => 500000]);
});

test('admin approves a manual payment and the shop is activated', function () {
    $this->actingAs($this->owner)->post(route('billing.manual'), [
        'plan_id' => $this->pro->id, 'cycle' => 'monthly', 'gateway' => 'manual_bkash',
        'transaction_id' => 'ABC123XYZ', 'sender_number' => '01811111111',
    ])->assertRedirect();

    $payment = Payment::withoutGlobalScopes()->firstOrFail();
    expect($payment->status)->toBe(SubscriptionPaymentStatus::Pending);

    $this->actingAs($this->admin)->post(route('admin.payments.approve', $payment))->assertRedirect();

    expect($payment->fresh()->status)->toBe(SubscriptionPaymentStatus::Paid)
        ->and($payment->fresh()->approved_by)->toBe($this->admin->id)
        ->and($this->shop->fresh()->subscription->plan_id)->toBe($this->pro->id)
        ->and($payment->fresh()->invoice)->not->toBeNull();

    $this->actingAs($this->admin)->get(route('admin.payments.invoice', $payment->fresh()->invoice))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('a rejected payment needs a reason and changes nothing', function () {
    $checkout = app(CheckoutService::class);
    $payment = $checkout->create($this->shop, $checkout->quote($this->shop, $this->pro, BillingCycle::Monthly), PaymentGatewayType::ManualNagad);

    $this->actingAs($this->admin)->post(route('admin.payments.reject', $payment))->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post(route('admin.payments.reject', $payment), ['reason' => 'TrxID মেলেনি'])->assertRedirect();

    expect($payment->fresh()->status)->toBe(SubscriptionPaymentStatus::Failed)
        ->and($payment->fresh()->rejected_reason)->toBe('TrxID মেলেনি');
});

test('extend adds days; suspend stops orders; both are audited', function () {
    $before = $this->shop->subscription->endsAt();

    $this->actingAs($this->admin)->post(route('admin.shops.extend', $this->shop), ['days' => 10])->assertRedirect();
    expect($this->shop->fresh()->subscription->endsAt()->diffInDays($before, true))->toEqualWithDelta(10, 0.01);

    $this->actingAs($this->admin)->post(route('admin.shops.suspend', $this->shop), ['suspend' => true])->assertRedirect();
    expect(app(OrderUsage::class)->acceptsOrders($this->shop->fresh()))->toBeFalse();
    $this->get(route('customer.shop', $this->shop->slug))->assertInertia(fn (Assert $p) => $p->where('shop.accepting', false)->where('shop.closed_reason', 'suspended'));

    $this->actingAs($this->admin)->post(route('admin.shops.suspend', $this->shop), ['suspend' => false]);
    expect(app(OrderUsage::class)->acceptsOrders($this->shop->fresh()))->toBeTrue()
        ->and(AuditLog::query()->pluck('action')->all())->toContain('shop.extended', 'shop.suspended', 'shop.unsuspended');
});

test('admin can put a shop on a plan by hand', function () {
    $business = Plan::query()->where('slug', 'business')->first();

    $this->actingAs($this->admin)->post(route('admin.shops.plan', $this->shop), [
        'plan_id' => $business->id, 'cycle' => 'yearly', 'until' => now()->addYear()->toDateString(),
    ])->assertRedirect();

    expect($this->shop->fresh()->plan()->id)->toBe($business->id);
});

test('login as owner shows the banner and goes back to the admin', function () {
    $this->actingAs($this->admin)->post(route('admin.shops.impersonate', $this->shop))->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($this->owner);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p->where('impersonating', true));
    expect(AuditLog::query()->where('action', 'shop.impersonated')->exists())->toBeTrue();

    $this->post(route('impersonate.stop'))->assertRedirect(route('admin.shops'));
    $this->assertAuthenticatedAs($this->admin);

    // An owner cannot "stop" into someone else's account.
    $this->actingAs($this->owner)->post(route('impersonate.stop'))->assertForbidden();
});

test('used coupons are deactivated, not deleted', function () {
    $this->actingAs($this->admin)->post(route('admin.coupons.store'), [
        'code' => 'eid25', 'type' => 'percent', 'value' => 25, 'is_active' => true,
    ])->assertRedirect();
    $coupon = Coupon::query()->where('code', 'EID25')->firstOrFail();

    $coupon->update(['used_count' => 1]);
    $this->actingAs($this->admin)->delete(route('admin.coupons.destroy', $coupon));
    expect($coupon->fresh())->not->toBeNull()->and($coupon->fresh()->is_active)->toBeFalse();

    $fresh = Coupon::create(['code' => 'NEW', 'type' => 'fixed', 'value' => 5000]);
    $this->actingAs($this->admin)->delete(route('admin.coupons.destroy', $fresh));
    expect(Coupon::query()->find($fresh->id))->toBeNull();
});

test('system settings save and are audited', function () {
    $this->actingAs($this->admin)->put(route('admin.settings.update'), [
        'default_yearly_discount_percent' => 20,
        'default_six_month_discount_percent' => 10,
        'price_rounding' => 'nearest_10',
        'trial_days' => 14,
        'currency' => 'BDT',
        'file_retention_hours' => 24,
        'latest_agent_version' => '1.0.0',
        'grace_days' => 5,
        'manual_bkash_number' => '01700000000',
        'referral_enabled' => false,
        'referral_reward_days_referrer' => 15,
        'referral_reward_days_referred' => 15,
        'referral_max_per_shop' => 5,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(Setting::get('grace_days'))->toBe(5)
        ->and(Setting::get('referral_enabled'))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'settings.updated')->exists())->toBeTrue();
});

test('the admin adds a photo size; new shops get it', function () {
    $size = [
        'name' => ['bn' => 'ভারতের ভিসা', 'en' => 'Passport'], 'width_mm' => 51, 'height_mm' => 51, 'width_px' => 602, 'height_px' => 602,
        'dpi' => 300, 'head_height_ratio' => 0.6, 'eye_line_ratio' => 0.4, 'max_kb' => null, 'output' => 'print', 'subject' => 'face',
        'default_copies' => 4, 'sort_order' => 8, 'is_active' => true, 'background' => '#dbeafe',
    ];

    $this->actingAs($this->owner)->post(route('admin.system.presets.store'), $size)->assertNotFound();

    $this->actingAs($this->admin)->post(route('admin.system.presets.store'), ['width_mm' => null] + $size)->assertSessionHasErrors('width_mm');
    $this->post(route('admin.system.presets.store'), $size)->assertSessionHasNoErrors();
    $this->post(route('admin.system.presets.store'), $size)->assertSessionHasNoErrors(); // same name: its own slug

    $preset = PhotoPreset::query()->where('slug', 'passport')->sole();
    expect($preset->engineRules())->toMatchArray(['background' => '#dbeafe', 'width_px' => 602, 'subject' => 'face'])
        ->and(PhotoPreset::query()->where('slug', 'passport-2')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'preset.created')->count())->toBe(2);

    [$new] = makeShop();
    expect($new->photoPresets()->whereKey($preset->id)->exists())->toBeTrue()
        ->and($this->shop->photoPresets()->whereKey($preset->id)->exists())->toBeFalse();
});

test('a digital size without mm can be saved, and keeps its other backgrounds', function () {
    $preset = PhotoPreset::query()->where('slug', 'teletalk-photo')->sole();
    $preset->update(['backgrounds' => ['#ffffff', '#2f80ed']]);

    $this->actingAs($this->admin)
        ->put(route('admin.system.presets.update', $preset), ['max_kb' => 90, 'background' => '#eeeeee'] + $preset->toArray())
        ->assertSessionHasNoErrors();

    expect($preset->fresh())->max_kb->toBe(90)->width_mm->toBeNull()->backgrounds->toBe(['#eeeeee', '#2f80ed']);
});
