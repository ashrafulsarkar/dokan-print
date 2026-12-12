<?php

namespace App\Services\Referrals;

use App\Enums\ReferralStatus;
use App\Enums\SubscriptionPaymentStatus;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\SubscriptionService;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;

/**
 * Shop referrals (§10.5): a new shop signs up with another shop's code → pending; its
 * first paid payment → qualified, and both shops get free days. Self-referrals (same
 * owner, same phone, same payment number) are rejected.
 */
class ReferralService
{
    public function __construct(private SubscriptionService $subscriptions, private AuditLogger $audit) {}

    public function enabled(): bool
    {
        return (bool) Setting::get('referral_enabled');
    }

    /** When a shop is created with a code (link cookie or typed at sign-up). */
    public function record(Shop $newShop, ?string $code): ?Referral
    {
        $code = $code !== null ? mb_strtoupper(trim($code)) : '';

        if ($code === '' || ! $this->enabled() || Referral::query()->where('referred_shop_id', $newShop->id)->exists()) {
            return null;
        }

        $referrer = Shop::query()->where('referral_code', $code)->first();

        if (! $referrer) {
            return null;
        }

        $reason = $this->selfReferral($referrer, $newShop);

        if (! $reason && $this->count($referrer) >= (int) Setting::get('referral_max_per_shop')) {
            $reason = 'limit';
        }

        return Referral::query()->create([
            'referrer_shop_id' => $referrer->id,
            'referred_shop_id' => $newShop->id,
            'code_used' => $code,
            'status' => $reason ? ReferralStatus::Rejected : ReferralStatus::Pending,
            'rejected_reason' => $reason,
        ]);
    }

    /**
     * The referred shop paid for the first time: both subscriptions get their free days.
     * Only once per referred shop, whatever happens later.
     */
    public function qualify(Shop $shop, ?Payment $payment = null): ?Referral
    {
        return DB::transaction(function () use ($shop, $payment) {
            $referral = Referral::query()->where('referred_shop_id', $shop->id)->lockForUpdate()->first();

            if (! $referral || $referral->status !== ReferralStatus::Pending || ! $this->enabled()) {
                return $referral;
            }

            $referrer = $referral->referrer;

            if (! $referrer || $referrer->isSuspended()) {
                $referral->forceFill(['status' => ReferralStatus::Rejected, 'rejected_reason' => 'referrer_inactive'])->save();

                return $referral;
            }

            if ($payment && $this->samePaymentNumber($referrer, $payment)) {
                $referral->forceFill(['status' => ReferralStatus::Rejected, 'rejected_reason' => 'same_payment_number'])->save();

                return $referral;
            }

            $forReferrer = (int) Setting::get('referral_reward_days_referrer');
            $forReferred = (int) Setting::get('referral_reward_days_referred');

            $referral->forceFill([
                'status' => ReferralStatus::Qualified,
                'qualified_at' => now(),
                'reward_days_referrer' => $forReferrer,
                'reward_days_referred' => $forReferred,
            ])->save();

            $this->subscriptions->extend($referrer, $forReferrer);
            $this->subscriptions->extend($shop, $forReferred);

            return $referral;
        });
    }

    /** Cancelled by the super admin; free days already given are taken back. */
    public function reject(Referral $referral, User $admin, string $reason): Referral
    {
        $before = ['status' => $referral->status->value];

        if ($referral->status === ReferralStatus::Qualified) {
            if ($referral->referrer) {
                $this->subscriptions->extend($referral->referrer, -(int) $referral->reward_days_referrer);
            }
            if ($referral->referred) {
                $this->subscriptions->extend($referral->referred, -(int) $referral->reward_days_referred);
            }
        }

        $referral->forceFill(['status' => ReferralStatus::Rejected, 'rejected_reason' => $reason])->save();
        $this->audit->log('referral.rejected', $referral, $before, ['status' => 'rejected', 'reason' => $reason], $admin);

        return $referral;
    }

    /** @return array{referred: int, qualified: int, free_days: int, pending: int} */
    public function stats(Shop $shop): array
    {
        $rows = Referral::query()->where('referrer_shop_id', $shop->id)->get();
        $qualified = $rows->where('status', ReferralStatus::Qualified);

        return [
            'referred' => $rows->where('status', '!=', ReferralStatus::Rejected)->count(),
            'pending' => $rows->where('status', ReferralStatus::Pending)->count(),
            'qualified' => $qualified->count(),
            'free_days' => (int) $qualified->sum('reward_days_referrer'),
        ];
    }

    /**
     * Shops that refer most (§11): rewarded first, then all non-cancelled referrals.
     *
     * @return list<array{shop: ?string, total: int, qualified: int}>
     */
    public function top(int $limit = 10): array
    {
        return Referral::query()
            ->select('referrer_shop_id')
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(case when status = 'qualified' then 1 else 0 end) as qualified")
            ->where('status', '!=', ReferralStatus::Rejected)
            ->groupBy('referrer_shop_id')->orderByDesc('qualified')->orderByDesc('total')->limit($limit)
            ->with('referrer:id,name')->get()
            ->map(fn ($r) => ['shop' => $r->referrer?->name, 'total' => (int) $r->total, 'qualified' => (int) $r->qualified])
            ->values()->all();
    }

    private function count(Shop $referrer): int
    {
        return Referral::query()->where('referrer_shop_id', $referrer->id)->where('status', '!=', ReferralStatus::Rejected)->count();
    }

    /** Same owner or the same phone number on either side = referring yourself. */
    private function selfReferral(Shop $referrer, Shop $new): ?string
    {
        if ($referrer->id === $new->id || $referrer->owner_id === $new->owner_id) {
            return 'same_owner';
        }

        $phones = fn (Shop $s) => array_filter([Phone::normalize((string) $s->phone), Phone::normalize((string) $s->owner?->phone)]);

        return array_intersect($phones($referrer), $phones($new)) !== [] ? 'same_phone' : null;
    }

    private function samePaymentNumber(Shop $referrer, Payment $payment): bool
    {
        $number = Phone::normalize($payment->sender_number);

        if (! $number) {
            return false;
        }

        return Payment::withoutGlobalScopes()
            ->where('shop_id', $referrer->id)
            ->where('status', SubscriptionPaymentStatus::Paid)
            ->whereNotNull('sender_number')
            ->get(['sender_number'])
            ->contains(fn (Payment $p) => Phone::normalize((string) $p->sender_number) === $number);
    }
}
