<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BillingCycle;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Plan;
use App\Models\Shop;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\OrderUsage;
use App\Services\Billing\SubscriptionService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Shops (§11.4): list, details, plan by hand, extend, suspend, impersonate. */
class ShopController extends Controller
{
    public function __construct(private AuditLogger $audit, private SubscriptionService $subscriptions) {}

    public function index(Request $request, OrderUsage $usage): Response
    {
        $q = trim((string) $request->query('q'));
        $status = (string) $request->query('status');
        $planId = $request->integer('plan');

        $shops = Shop::query()
            ->with(['owner:id,name,email,phone', 'subscription.plan', 'devices' => fn ($d) => $d->withoutGlobalScopes()->whereNull('revoked_at')])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('name', 'like', "%{$q}%")->orWhere('slug', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")
                ->orWhereHas('owner', fn ($o) => $o->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
            ->when($planId, fn ($query) => $query->whereHas('subscription', fn ($s) => $s->where('plan_id', $planId)))
            ->when($status === 'suspended', fn ($query) => $query->whereNotNull('suspended_at'))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $locale = app()->getLocale();
        $rows = $shops->getCollection()
            ->map(fn (Shop $s) => $this->row($s, $usage, $locale))
            ->when($status && $status !== 'suspended', fn ($c) => $c->where('status', $status)->values());

        return Inertia::render('admin/Shops', [
            'shops' => $rows,
            'links' => ['prev' => $shops->previousPageUrl(), 'next' => $shops->nextPageUrl()],
            'filters' => ['q' => $q, 'status' => $status, 'plan' => $planId ?: null],
            'plans' => Plan::query()->orderBy('sort_order')->get(['id', 'slug', 'name']),
        ]);
    }

    public function show(Shop $shop, OrderUsage $usage): Response
    {
        $locale = app()->getLocale();
        $shop->load(['owner', 'subscription.plan', 'users']);

        return Inertia::render('admin/ShopDetail', [
            'shop' => $this->row($shop, $usage, $locale) + [
                'address' => $shop->address,
                'district' => $shop->district,
                'referral_code' => $shop->referral_code,
                'upload_url' => $shop->uploadUrl(),
                'members' => $shop->users->map(fn ($u) => ['name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role]),
                'devices' => Device::withoutGlobalScopes()->where('shop_id', $shop->id)->whereNull('revoked_at')->get()
                    ->map(fn (Device $d) => ['name' => $d->name, 'online' => $d->isOnline(), 'version' => $d->agent_version, 'last_seen_at' => $d->last_seen_at?->toIso8601String()]),
                'cycle' => $shop->subscription?->billing_cycle?->value,
            ],
            'payments' => $shop->payments()->with('plan')->latest('id')->limit(20)->get()->map(fn ($p) => [
                'id' => $p->id, 'date' => $p->created_at->toIso8601String(), 'amount' => Money::format($p->amount, $locale),
                'gateway' => $p->gateway->value, 'status' => $p->status->value, 'transaction_id' => $p->transaction_id,
                'plan' => $p->plan?->name[$locale] ?? null,
            ]),
            'audit' => AuditLog::query()->where('shop_id', $shop->id)->with('user:id,name')->latest('id')->limit(20)->get(),
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'slug', 'name']),
        ]);
    }

    public function changePlan(Request $request, Shop $shop): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'cycle' => ['required', Rule::enum(BillingCycle::class)],
            'until' => ['nullable', 'date', 'after:today'],
        ]);
        $before = $this->state($shop);

        $this->subscriptions->changePlan(
            $shop,
            Plan::query()->findOrFail($data['plan_id']),
            BillingCycle::from($data['cycle']),
            isset($data['until']) ? Carbon::parse($data['until'])->endOfDay() : null,
        );

        $this->audit->log('shop.plan_changed', $shop, $before, $this->state($shop->fresh()), $request->user(), $shop->id);

        return back();
    }

    /** Extend the paid period or the trial by some days. */
    public function extend(Request $request, Shop $shop): RedirectResponse
    {
        $days = (int) $request->validate(['days' => ['required', 'integer', 'min:1', 'max:730']])['days'];
        $before = $this->state($shop);
        $this->subscriptions->extend($shop, $days);
        $this->audit->log('shop.extended', $shop, $before, $this->state($shop->fresh()) + ['days' => $days], $request->user(), $shop->id);

        return back();
    }

    public function suspend(Request $request, Shop $shop): RedirectResponse
    {
        $suspend = $request->boolean('suspend');
        $shop->forceFill(['suspended_at' => $suspend ? now() : null])->save();
        $this->audit->log($suspend ? 'shop.suspended' : 'shop.unsuspended', $shop, null, null, $request->user(), $shop->id);

        return back();
    }

    /**
     * Log in as the shop owner to help them (§11.4). Audited; a red banner shows on every
     * page with a way back. Never into another super admin's account.
     */
    public function impersonate(Request $request, Shop $shop): RedirectResponse
    {
        $owner = $shop->owner;
        abort_if(! $owner || $owner->is_super_admin, 422);

        $adminId = $request->user()->id;
        $this->audit->log('shop.impersonated', $shop, null, ['as' => $owner->id], $request->user(), $shop->id);

        Auth::login($owner);
        $request->session()->regenerate();
        $request->session()->put('impersonator_id', $adminId);
        $request->session()->put('current_shop_id', $shop->id);

        return redirect()->route('dashboard');
    }

    /** @return array<string, mixed> */
    private function row(Shop $shop, OrderUsage $usage, string $locale): array
    {
        $sub = $shop->subscription;

        return [
            'id' => $shop->id,
            'name' => $shop->name,
            'slug' => $shop->slug,
            'phone' => $shop->phone,
            'owner' => $shop->owner ? ['name' => $shop->owner->name, 'email' => $shop->owner->email] : null,
            'plan' => $sub?->plan ? ($sub->plan->name[$locale] ?? $sub->plan->slug) : null,
            'plan_id' => $sub?->plan_id,
            'status' => $shop->isSuspended() ? 'suspended' : ($sub?->effectiveStatus()->value ?? 'expired'),
            'ends_at' => $sub?->endsAt()?->toIso8601String(),
            'orders_month' => $usage->ordersThisMonth($shop),
            'agent_online' => $shop->relationLoaded('devices')
                ? $shop->devices->contains(fn (Device $d) => $d->isOnline())
                : Device::withoutGlobalScopes()->where('shop_id', $shop->id)->whereNull('revoked_at')->get()->contains(fn (Device $d) => $d->isOnline()),
            'suspended' => $shop->isSuspended(),
            'created_at' => $shop->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function state(Shop $shop): array
    {
        $sub = $shop->subscriptions()->latest('id')->first();

        return ['plan_id' => $sub?->plan_id, 'cycle' => $sub?->billing_cycle?->value, 'status' => $sub?->status->value, 'ends_at' => $sub?->endsAt()?->toIso8601String()];
    }
}
