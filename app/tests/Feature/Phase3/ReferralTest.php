<?php

use App\Actions\Shops\CreateShop;
use App\Enums\BillingCycle;
use App\Enums\PaymentGatewayType;
use App\Enums\ReferralStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\CheckoutService;
use App\Services\Billing\SubscriptionService;
use App\Services\Referrals\ReferralService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    fakeStorage();
    Notification::fake();
    [$this->referrer, $this->referrerOwner] = makeShop();
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    $this->pro = Plan::query()->where('slug', 'pro')->first();
});

function referredShop(?string $code, array $userAttrs = [], array $shopData = [])
{
    $user = User::factory()->create($userAttrs);

    return app(CreateShop::class)->handle($user, ['name' => 'New shop'] + $shopData + ['referral_code' => $code]);
}

function payFor($shop, $plan, string $sender = '01922222222'): Payment
{
    $checkout = app(CheckoutService::class);
    $quote = $checkout->quote($shop, $plan, BillingCycle::Monthly);
    $payment = $checkout->submitManual($shop, $quote, PaymentGatewayType::ManualBkash, 'T'.random_int(10000000, 99999999), $sender);

    return $checkout->approve($payment, User::query()->where('is_super_admin', true)->first());
}

test('the first paid payment of a referred shop gives both shops a free month', function () {
    Setting::put('referral_reward_days_referrer', 30);
    Setting::put('referral_reward_days_referred', 30);

    $new = referredShop(strtolower($this->referrer->referral_code));
    $referral = Referral::query()->sole();
    expect($referral->status)->toBe(ReferralStatus::Pending);

    $referrerEnd = $this->referrer->fresh()->subscription->endsAt();

    // Finishing the trial is not enough — only paying counts.
    $this->travel(20)->days();
    app(SubscriptionService::class)->tick();
    expect($referral->fresh()->status)->toBe(ReferralStatus::Pending);

    $payment = payFor($new, $this->pro);
    $newEnd = $new->fresh()->subscription->current_period_end;

    expect($referral->fresh()->status)->toBe(ReferralStatus::Qualified)
        ->and($this->referrer->fresh()->subscription->endsAt()->diffInDays($referrerEnd->isFuture() ? $referrerEnd : now(), true))->toBeGreaterThanOrEqual(29)
        // The referred shop: a paid month + 30 free days.
        ->and((int) round(now()->diffInDays($newEnd)))->toBeGreaterThanOrEqual(59);

    expect(app(ReferralService::class)->stats($this->referrer->fresh()))
        ->toMatchArray(['referred' => 1, 'qualified' => 1, 'free_days' => 30]);
});

test('the same shop is rewarded only once', function () {
    $new = referredShop($this->referrer->referral_code);
    payFor($new, $this->pro);
    $after = $this->referrer->fresh()->subscription->endsAt();

    payFor($new, $this->pro, '01933333333'); // second payment
    expect($this->referrer->fresh()->subscription->endsAt()->equalTo($after))->toBeTrue()
        ->and(Referral::query()->count())->toBe(1);

    // And the code cannot be applied to it a second time.
    expect(app(ReferralService::class)->record($new, $this->referrer->referral_code))->toBeNull();
});

test('referring yourself is refused: same owner, same phone or same payment number', function () {
    // Same owner opens a second shop with their own code.
    $second = app(CreateShop::class)->handle($this->referrerOwner, ['name' => 'Branch', 'referral_code' => $this->referrer->referral_code]);
    expect(Referral::query()->where('referred_shop_id', $second->id)->first()->rejected_reason)->toBe('same_owner');

    // Same phone number on the shops.
    $this->referrer->update(['phone' => '01712345678']);
    $phoneTwin = referredShop($this->referrer->referral_code, [], ['phone' => '+880 1712-345678']);
    expect(Referral::query()->where('referred_shop_id', $phoneTwin->id)->first()->status)->toBe(ReferralStatus::Rejected);

    // Same bKash number paying for both shops.
    payFor($this->referrer, $this->pro, '01755555555');
    $endBefore = $this->referrer->fresh()->subscription->endsAt();
    $payTwin = referredShop($this->referrer->referral_code);
    payFor($payTwin, $this->pro, '01755555555');

    $referral = Referral::query()->where('referred_shop_id', $payTwin->id)->first();
    expect($referral->status)->toBe(ReferralStatus::Rejected)
        ->and($referral->rejected_reason)->toBe('same_payment_number')
        ->and($this->referrer->fresh()->subscription->endsAt()->equalTo($endBefore))->toBeTrue();
});

test('the referral link is remembered through sign-up; limits and the switch are respected', function () {
    $this->get(route('referral.link', $this->referrer->referral_code))->assertRedirect(route('pricing'));

    $this->post(route('register.store'), [
        'name' => 'Karim', 'email' => 'karim@example.com', 'password' => 'Password-123!x', 'password_confirmation' => 'Password-123!x',
    ]);
    $karim = User::query()->where('email', 'karim@example.com')->first();
    expect($karim->referral_code_used)->toBe($this->referrer->referral_code);

    $shop = app(CreateShop::class)->handle($karim, ['name' => 'Karim Print']);
    expect(Referral::query()->where('referred_shop_id', $shop->id)->first()?->status)->toBe(ReferralStatus::Pending);

    Setting::put('referral_max_per_shop', 1);
    $over = referredShop($this->referrer->referral_code);
    expect(Referral::query()->where('referred_shop_id', $over->id)->first()->rejected_reason)->toBe('limit');

    Setting::put('referral_enabled', false);
    expect(app(ReferralService::class)->record(referredShop(null), $this->referrer->referral_code))->toBeNull();
});

test('the super admin can reject a pending referral, so no reward follows', function () {
    $new = referredShop($this->referrer->referral_code);
    $referral = Referral::query()->sole();
    app(ReferralService::class)->reject($referral, $this->admin, 'fake shop');

    $before = $this->referrer->fresh()->subscription->endsAt();
    payFor($new, $this->pro);

    expect($referral->fresh()->status)->toBe(ReferralStatus::Rejected)
        ->and($this->referrer->fresh()->subscription->endsAt()->equalTo($before))->toBeTrue();
});
