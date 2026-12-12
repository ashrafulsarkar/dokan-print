<?php

namespace App\Services\Admin;

use App\Enums\BillingCycle;
use App\Enums\PrintJobStatus;
use App\Enums\SubscriptionPaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\Subscription;
use Illuminate\Support\Collection;

/**
 * Super admin dashboard numbers (§11.1): shops by state, MRR, this month's revenue,
 * sign-ups and churn, and today's orders and printed pages across the whole system.
 */
class AdminMetrics
{
    /** @return array<string, int|float> */
    public function summary(): array
    {
        $latest = $this->latestSubscriptions();
        $states = $latest->groupBy(fn (Subscription $s) => $s->effectiveStatus()->value)->map->count();
        $monthStart = now()->startOfMonth();

        // MRR: what paying shops bring per month (yearly price spread over 12 months).
        $mrr = $latest
            ->filter(fn (Subscription $s) => $s->effectiveStatus() === SubscriptionStatus::Active && $s->price_paid > 0)
            ->sum(fn (Subscription $s) => $s->billing_cycle === BillingCycle::Yearly ? intdiv($s->price_paid, 12) : $s->price_paid);

        $revenue = Payment::withoutGlobalScopes()->where('status', SubscriptionPaymentStatus::Paid)
            ->where('paid_at', '>=', $monthStart)->sum('amount');

        // Churn: shops whose access ran out this month, against those paying at its start.
        $graceDays = (int) Setting::get('grace_days');
        $churned = $latest->filter(function (Subscription $s) use ($monthStart, $graceDays) {
            $end = $s->endsAt()?->addDays($graceDays);

            return $s->price_paid > 0 && $end && $end->gte($monthStart) && $end->isPast();
        })->count();
        $payingAtStart = $latest->filter(fn (Subscription $s) => $s->price_paid > 0 && $s->current_period_start?->lt($monthStart))->count();

        $todayOrders = Order::withoutGlobalScopes()->where('created_at', '>=', now()->startOfDay())->count();
        $todayPages = PrintJob::withoutGlobalScopes()
            ->join('order_items', 'order_items.id', '=', 'print_jobs.order_item_id')
            ->where('print_jobs.status', PrintJobStatus::Printed)
            ->where('print_jobs.finished_at', '>=', now()->startOfDay())
            ->selectRaw('coalesce(sum(coalesce(order_items.page_count, 1) * coalesce(order_items.copies, 1)), 0) as pages')
            ->value('pages');

        return [
            'shops_total' => Shop::query()->count(),
            'shops_active' => (int) ($states[SubscriptionStatus::Active->value] ?? 0),
            'shops_trial' => (int) ($states[SubscriptionStatus::Trialing->value] ?? 0),
            'shops_grace' => (int) ($states[SubscriptionStatus::Grace->value] ?? 0),
            'shops_expired' => (int) ($states[SubscriptionStatus::Expired->value] ?? 0) + Shop::query()->whereDoesntHave('subscriptions')->count(),
            'shops_suspended' => Shop::query()->whereNotNull('suspended_at')->count(),
            'mrr' => (int) $mrr,
            'revenue_month' => (int) $revenue,
            'signups_month' => Shop::query()->where('created_at', '>=', $monthStart)->count(),
            'churn_percent' => $payingAtStart > 0 ? round($churned * 100 / $payingAtStart, 1) : 0,
            'orders_today' => $todayOrders,
            'pages_today' => (int) $todayPages,
            'pending_payments' => Payment::withoutGlobalScopes()->where('status', SubscriptionPaymentStatus::Pending)->count(),
        ];
    }

    /** @return Collection<int, Subscription> one (the newest) per shop */
    public function latestSubscriptions(): Collection
    {
        return Subscription::withoutGlobalScopes()
            ->whereIn('id', Subscription::withoutGlobalScopes()->selectRaw('max(id)')->groupBy('shop_id'))
            ->get();
    }
}
