<?php

use App\Actions\Shops\CreateShop;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionStatus;
use App\Exceptions\OrderLimitReached;
use App\Models\CreditCustomer;
use App\Models\Device;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\RenewalReminder;
use App\Notifications\UsageLimitWarning;
use App\Services\Billing\Entitlements;
use App\Services\Billing\OrderUsage;
use App\Services\Billing\SubscriptionService;
use App\Services\Devices\DeviceService;
use App\Services\Uploads\ChunkedUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    fakeStorage();
    Notification::fake();
    [$this->shop, $this->owner] = makeShop();
});

test('a new shop gets a free trial of the popular plan, or of the plan picked on the pricing page', function () {
    $sub = $this->shop->subscription;

    expect($sub->status)->toBe(SubscriptionStatus::Trialing)
        ->and($sub->plan->slug)->toBe('pro')
        ->and($sub->price_paid)->toBe(0)
        ->and((int) round(now()->diffInDays($sub->trial_ends_at)))->toBe(14);

    Plan::query()->where('slug', 'business')->update(['trial_days' => 7]);
    $user = User::factory()->create();
    $shop = app(CreateShop::class)->handle($user, ['name' => 'B', 'plan' => 'business']);

    expect($shop->plan()->slug)->toBe('business')
        ->and((int) round(now()->diffInDays($shop->subscription->trial_ends_at)))->toBe(7);
});

test('after the trial: grace days with a warning, then only the billing page', function () {
    Setting::put('grace_days', 3);
    $customerPage = route('customer.shop', $this->shop->slug);

    $this->travel(15)->days();
    expect(app(Entitlements::class)->status($this->shop->fresh()))->toBe(SubscriptionStatus::Grace);
    $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
        ->assertInertia(fn ($p) => $p->where('billing.banner', 'grace'));
    expect(quickOrder($this->shop->fresh()))->not->toBeNull();

    $this->travel(3)->days();
    $shop = $this->shop->fresh();
    expect(app(Entitlements::class)->isLocked($shop))->toBeTrue();
    $this->get(route('dashboard'))->assertRedirect(route('billing'));
    $this->get(route('dashboard.credit'))->assertRedirect(route('billing'));
    $this->get(route('billing'))->assertOk();

    // Customers can no longer order, and are told so politely.
    $this->get($customerPage)->assertInertia(fn ($p) => $p->where('shop.accepting', false)->where('shop.closed_reason', 'expired'));
    expect(fn () => quickOrder($shop))->toThrow(OrderLimitReached::class);
});

test('monthly order limit: e-mail at 80% and 100% once, then new orders stop; cancelled ones do not count', function () {
    setPlanFeature('pro', 'orders_per_month', 5);
    $shop = putOnPlan($this->shop, 'pro');

    $orders = collect(range(1, 3))->map(fn () => quickOrder($shop));
    Notification::assertNothingSent();

    quickOrder($shop); // 4 of 5 = 80%
    Notification::assertSentTo($this->owner, UsageLimitWarning::class, 1);

    $orders[0]->forceFill(['status' => OrderStatus::Cancelled])->save(); // back to 3
    quickOrder($shop);
    quickOrder($shop); // 5 of 5 = 100%
    Notification::assertSentTo($this->owner, UsageLimitWarning::class, 2);

    expect(fn () => quickOrder($shop))->toThrow(OrderLimitReached::class);
    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn ($p) => $p->where('billing.banner', 'usage_full')->where('billing.usage.percent', 100));

    // Next month the allowance starts again; no more e-mails for the old month.
    $this->travelTo(now()->addMonthNoOverflow()->startOfMonth()->addDay());
    $shop->refresh();
    app(Entitlements::class)->refresh($shop);
    expect(quickOrder($shop))->not->toBeNull();
    Notification::assertSentTo($this->owner, UsageLimitWarning::class, 2);
});

test('unlimited plans never stop orders', function () {
    $shop = putOnPlan($this->shop, 'business');
    setPlanFeature('business', 'orders_per_month', -1);

    foreach (range(1, 3) as $i) {
        quickOrder($shop);
    }

    expect(app(OrderUsage::class)->percent($shop))->toBeNull();
});

test('device and staff limits follow the plan', function () {
    $shop = putOnPlan($this->shop, 'starter'); // 1 device, 1 staff

    pairDevice($shop);
    expect(fn () => app(DeviceService::class)->createPairing($shop, 'Second PC'))->toThrow(ValidationException::class);

    $this->actingAs($this->owner)->post(route('shop.staff.invite'), ['email' => 'one@example.com'])->assertSessionHasNoErrors();
    $this->post(route('shop.staff.invite'), ['email' => 'two@example.com'])->assertSessionHasErrors('email');
    // Inviting the same address again just replaces the invitation.
    $this->post(route('shop.staff.invite'), ['email' => 'one@example.com'])->assertSessionHasNoErrors();
});

test('a downgrade keeps extra devices and staff but asks the owner to remove them', function () {
    pairDevice($this->shop);
    pairDevice($this->shop, 'Second PC');
    $shop = putOnPlan($this->shop, 'starter');

    expect(Device::withoutGlobalScopes()->where('shop_id', $shop->id)->whereNull('revoked_at')->count())->toBe(2);
    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn ($p) => $p->where('billing.over.devices', ['used' => 2, 'limit' => 1])->where('billing.banner', 'over_limit'));
});

test('features outside the plan are refused; starter has no NID tool, services or new credit', function () {
    $shop = putOnPlan($this->shop, 'starter');
    $order = quickOrder($shop);

    $this->actingAs($this->owner)
        ->post(route('dashboard.orders.card-copy', $order), ['front' => cardJpeg(), 'kind' => 'nid'])
        ->assertRedirect();
    expect($order->items()->withoutGlobalScopes()->count())->toBe(1);

    $this->get(route('shop.services'))->assertRedirect(route('billing'));
    $this->post(route('dashboard.credit.store'), ['name' => 'X', 'phone' => '01711111111'])->assertRedirect();
    expect(CreditCustomer::withoutGlobalScopes()->count())->toBe(0);

    // The credit book itself stays open so money already owed can be collected.
    $this->get(route('dashboard.credit'))->assertOk();
    $this->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('billing.features.nid_tool', false)->where('billing.features.photo_tool', true));
});

test('file size limit and saved photos follow the plan', function () {
    $uploads = app(ChunkedUploadService::class);
    expect($uploads->maxBytes($this->shop))->toBe(20 * 1024 * 1024); // pro

    $shop = putOnPlan($this->shop, 'starter');
    expect($uploads->maxBytes($shop))->toBe(10 * 1024 * 1024);

    $this->get(route('customer.shop', $shop->slug))->assertInertia(fn ($p) => $p->where('shop.keep_photos_allowed', false));
});

test('own logo is a Business feature', function () {
    $logo = UploadedFile::fake()->image('logo.png', 200, 200);
    $form = ['name' => 'Shop', 'slug' => $this->shop->slug, 'is_open' => true, 'logo' => $logo];

    $this->actingAs($this->owner)->post(route('shop.profile.update'), $form)->assertSessionHasErrors('logo');

    putOnPlan($this->shop, 'business');
    $form['logo'] = UploadedFile::fake()->image('logo.png', 200, 200);
    $this->post(route('shop.profile.update'), $form)->assertSessionHasNoErrors();
    expect($this->shop->fresh()->logo_path)->not->toBeNull();
});

test('reminders go out 7 days and 1 day before the end and when grace starts, once each', function () {
    $service = app(SubscriptionService::class);

    $this->travel(6)->days(); // 8 days left
    $service->tick();
    Notification::assertNothingSent();

    $this->travel(3)->days(); // 5 days left
    $service->tick();
    $service->tick();
    Notification::assertSentToTimes($this->owner, RenewalReminder::class, 1);

    $this->travel(4)->days(); // < 1 day left
    $service->tick();
    Notification::assertSentToTimes($this->owner, RenewalReminder::class, 2);

    $this->travel(2)->days(); // in grace
    $service->tick();
    Notification::assertSentToTimes($this->owner, RenewalReminder::class, 3);
    expect($this->shop->subscription()->first()->status)->toBe(SubscriptionStatus::Grace);
});
