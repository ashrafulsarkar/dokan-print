<?php

namespace App\Services\Billing;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\Subscription;
use App\Notifications\RenewalReminder;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Subscription lifecycle (§10.1): free trial for a new shop, paid periods, plan changes,
 * free days from referrals or the admin, and the daily status/reminder run.
 */
class SubscriptionService
{
    public function __construct(private Entitlements $entitlements) {}

    /** The plan a new shop tries: the one chosen on the pricing page, else the popular one. */
    public function trialPlan(?string $slug = null): ?Plan
    {
        $plans = Plan::query()->where('is_active', true);

        if ($slug && ($chosen = (clone $plans)->where('is_visible', true)->where('slug', $slug)->first())) {
            return $chosen;
        }

        return $plans->orderByDesc('is_popular')->orderBy('sort_order')->first();
    }

    public function startTrial(Shop $shop, ?Plan $plan = null): ?Subscription
    {
        $plan ??= $this->trialPlan();

        if (! $plan) {
            return null;
        }

        $days = $plan->trial_days ?: (int) Setting::get('trial_days');
        $now = now();

        $subscription = Subscription::withoutGlobalScopes()->create([
            'shop_id' => $shop->id,
            'plan_id' => $plan->id,
            'billing_cycle' => BillingCycle::Monthly,
            'price_paid' => 0,
            'status' => SubscriptionStatus::Trialing,
            'trial_ends_at' => $now->copy()->addDays($days),
            'current_period_start' => $now,
            'current_period_end' => $now->copy()->addDays($days),
        ]);

        $this->entitlements->refresh($shop);

        return $subscription;
    }

    /**
     * A paid payment buys a period (§10.4). Same plan → the period is added after the
     * current one (or starts now if it already ran out). Another plan → it starts now,
     * and the unused value of the old paid period, or the days left of a trial, is added.
     *
     * @return array{0: Subscription, 1: CarbonInterface} the subscription and when the paid time starts
     */
    public function activate(Payment $payment): array
    {
        return DB::transaction(function () use ($payment) {
            $shop = $payment->shop()->withoutGlobalScopes()->firstOrFail();
            $plan = $payment->plan()->firstOrFail();
            $cycle = $payment->billing_cycle ?? BillingCycle::Monthly;
            $current = $shop->subscriptions()->latest('id')->lockForUpdate()->first();
            $now = now();
            $currentEnd = $current?->endsAt();
            $stillRunning = $currentEnd && $currentEnd->gt($now);

            if ($current && $current->plan_id === $plan->id && $current->billing_cycle === $cycle && ! $current->isTrial()) {
                $start = $stillRunning ? $currentEnd : $now;
                $paidFrom = $start;
                $current->forceFill([
                    'status' => SubscriptionStatus::Active,
                    'price_paid' => $payment->amount,
                    'current_period_start' => $stillRunning ? $current->current_period_start : $now,
                    'current_period_end' => $this->addCycle($start, $cycle),
                    'cancelled_at' => null,
                    'reminders' => null,
                ])->save();
                $subscription = $current;
            } else {
                $end = $this->addCycle($now, $cycle);
                $paidFrom = $now;

                if ($current && $stillRunning) {
                    $end = $end->addSeconds($this->carriedOverSeconds($current, $plan, $cycle, $now));
                    $current->forceFill(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => $now])->save();
                }

                $subscription = Subscription::withoutGlobalScopes()->create([
                    'shop_id' => $shop->id,
                    'plan_id' => $plan->id,
                    'billing_cycle' => $cycle,
                    'price_paid' => $payment->amount,
                    'status' => SubscriptionStatus::Active,
                    'current_period_start' => $now,
                    'current_period_end' => $end,
                ]);
            }

            $payment->forceFill(['subscription_id' => $subscription->id])->save();
            $this->entitlements->refresh($shop);

            return [$subscription, $paidFrom];
        });
    }

    /**
     * Free days (referral reward, admin): added after the current end, or from today.
     * Negative days take them back again (a cancelled referral), from the current end.
     */
    public function extend(Shop $shop, int $days): ?Subscription
    {
        $subscription = $shop->subscriptions()->latest('id')->first();

        if (! $subscription || $days === 0) {
            return $subscription;
        }

        $end = $subscription->endsAt();
        $base = $days < 0 ? ($end ?? now()) : ($end && $end->isFuture() ? $end : now());
        $newEnd = $base->copy()->addDays($days);
        $wasExpired = $subscription->effectiveStatus() === SubscriptionStatus::Expired;

        $subscription->forceFill([
            'current_period_end' => $newEnd,
            'trial_ends_at' => $subscription->isTrial() ? $newEnd : $subscription->trial_ends_at,
            'status' => $subscription->status === SubscriptionStatus::Expired || ($wasExpired && $subscription->status === SubscriptionStatus::Grace)
                ? SubscriptionStatus::Active
                : $subscription->status,
            'reminders' => null,
        ])->save();

        $this->entitlements->refresh($shop);

        return $subscription;
    }

    /** Admin sets the plan by hand (§11.4), keeping the current end date unless one is given. */
    public function changePlan(Shop $shop, Plan $plan, BillingCycle $cycle, ?CarbonInterface $until = null): Subscription
    {
        $current = $shop->subscriptions()->latest('id')->first();
        $end = $until ?? ($current?->endsAt()?->isFuture() ? $current->endsAt() : $this->addCycle(now(), $cycle));

        if ($current) {
            $current->forceFill(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()])->save();
        }

        $subscription = Subscription::withoutGlobalScopes()->create([
            'shop_id' => $shop->id,
            'plan_id' => $plan->id,
            'billing_cycle' => $cycle,
            'price_paid' => $current?->price_paid ?? 0,
            'status' => $current?->isTrial() && ! $until ? SubscriptionStatus::Trialing : SubscriptionStatus::Active,
            'trial_ends_at' => $current?->isTrial() && ! $until ? $end : null,
            'current_period_start' => now(),
            'current_period_end' => $end,
        ]);

        $this->entitlements->refresh($shop);

        return $subscription;
    }

    public function addCycle(CarbonInterface $from, BillingCycle $cycle): CarbonInterface
    {
        return $cycle === BillingCycle::Yearly ? $from->copy()->addYearNoOverflow() : $from->copy()->addMonthNoOverflow();
    }

    /**
     * Time carried over to a new plan: trial days as they are; a paid period by its
     * unused value, turned into time on the new plan at the new plan's daily price.
     */
    private function carriedOverSeconds(Subscription $current, Plan $plan, BillingCycle $cycle, CarbonInterface $now): int
    {
        $left = max(0, $now->diffInSeconds($current->endsAt(), false));

        if ($current->isTrial()) {
            return (int) $left;
        }

        // Value per second of one paid cycle (a period can be longer when trial days or
        // free days were added; those extra days carry no money).
        $end = $current->endsAt();
        $cycleStart = $current->billing_cycle === BillingCycle::Yearly ? $end->subYearNoOverflow() : $end->subMonthNoOverflow();
        $periodSeconds = max(1, $cycleStart->diffInSeconds($end));
        $unusedValue = $current->price_paid * min($left, $periodSeconds) / $periodSeconds;
        $pricing = app(PlanPricing::class);
        $newPrice = $cycle === BillingCycle::Yearly ? $pricing->yearlyPrice($plan) : $plan->monthly_price;
        $newPeriodSeconds = $now->diffInSeconds($this->addCycle($now, $cycle));

        return $newPrice > 0 ? (int) round($unusedValue / $newPrice * $newPeriodSeconds) : (int) $left;
    }

    /**
     * Daily run: store the status worked out from the dates, and send the renewal
     * reminders 7 days and 1 day before the end (§10.4), and once when grace starts.
     *
     * @return array{updated: int, reminders: int}
     */
    public function tick(): array
    {
        $updated = 0;
        $reminders = 0;

        $latest = Subscription::withoutGlobalScopes()
            ->whereIn('id', Subscription::withoutGlobalScopes()->selectRaw('max(id)')->groupBy('shop_id'))
            ->with(['plan', 'shop.owner'])
            ->get();

        foreach ($latest as $subscription) {
            $status = $subscription->effectiveStatus();

            if ($status !== $subscription->status && $subscription->status !== SubscriptionStatus::Cancelled) {
                $subscription->status = in_array($status, [SubscriptionStatus::Active, SubscriptionStatus::Trialing], true) ? $subscription->status : $status;
                $updated++;
            }

            $kind = $this->reminderDue($subscription, $status);
            $sent = $subscription->reminders ?? [];

            if ($kind && ! isset($sent[$kind]) && $subscription->shop?->owner) {
                $subscription->shop->owner->notify(new RenewalReminder($subscription->shop, $subscription, $kind));
                $sent[$kind] = now()->toIso8601String();
                $subscription->reminders = $sent;
                $reminders++;
            }

            if ($subscription->isDirty()) {
                $subscription->save();
            }
        }

        return ['updated' => $updated, 'reminders' => $reminders];
    }

    private function reminderDue(Subscription $subscription, SubscriptionStatus $status): ?string
    {
        if ($status === SubscriptionStatus::Grace) {
            return 'grace';
        }

        $end = $subscription->endsAt();

        if (! $end || ! in_array($status, [SubscriptionStatus::Active, SubscriptionStatus::Trialing], true)) {
            return null;
        }

        $hours = now()->diffInHours($end, false);

        return match (true) {
            $hours <= 24 => '1d',
            $hours <= 24 * 7 => '7d',
            default => null,
        };
    }
}
