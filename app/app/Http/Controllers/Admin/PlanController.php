<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BillingCycle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlanRequest;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\PlanAdmin;
use App\Services\Billing\PlanPricing;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Plans (§11.2): create, edit with live price preview, order, hide, archive. */
class PlanController extends Controller
{
    public function __construct(private PlanAdmin $plans) {}

    public function index(PlanPricing $pricing): Response
    {
        $counts = Subscription::withoutGlobalScopes()
            ->whereIn('id', Subscription::withoutGlobalScopes()->selectRaw('max(id)')->groupBy('shop_id'))
            ->selectRaw('plan_id, count(*) as n')->groupBy('plan_id')->pluck('n', 'plan_id');

        return Inertia::render('admin/Plans', [
            'plans' => Plan::query()->with('features')->orderBy('sort_order')->get()->map(fn (Plan $p) => [
                ...$p->only(['id', 'slug', 'name', 'description', 'trial_days', 'sort_order', 'is_popular', 'is_visible', 'is_active', 'yearly_discount_percent', 'six_month_discount_percent']),
                'monthly_price' => $p->monthly_price / 100,
                'yearly_price_override' => $p->yearly_price_override !== null ? $p->yearly_price_override / 100 : null,
                'yearly_display' => Money::format($pricing->yearlyPrice($p), null, false),
                'six_month_price_override' => $p->six_month_price_override !== null ? $p->six_month_price_override / 100 : null,
                'six_month_display' => Money::format($pricing->sixMonthPrice($p), null, false),
                'features' => $p->features->pluck('value', 'key'),
                'shops' => (int) ($counts[$p->id] ?? 0),
            ]),
            'audit' => AuditLog::query()->where('action', 'like', 'plan.%')->with('user:id,name')->latest('id')->limit(30)->get(),
        ]);
    }

    public function store(PlanRequest $request): RedirectResponse
    {
        $this->plans->save(null, $request->planData(), $request->user());

        return back();
    }

    public function update(PlanRequest $request, Plan $plan): RedirectResponse
    {
        $this->plans->save($plan, $request->planData(), $request->user());

        return back();
    }

    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'exists:plans,id']])['ids'];
        $this->plans->reorder($ids, $request->user());

        return back();
    }

    public function archive(Request $request, Plan $plan): RedirectResponse
    {
        $this->plans->archive($plan, $request->user());

        return back();
    }

    /**
     * "বার্ষিক দাম হবে ৳৫,৭৫০ (মাসে ৳৪৭৯)" for values not saved yet — computed by the same
     * PlanPricing class as checkout, so the preview cannot disagree with the real price.
     */
    public function preview(Request $request, PlanPricing $pricing): JsonResponse
    {
        $data = $request->validate([
            'monthly_price' => ['required', 'numeric', 'min:0'],
            'yearly_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'yearly_price_override' => ['nullable', 'numeric', 'min:0'],
            'six_month_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'six_month_price_override' => ['nullable', 'numeric', 'min:0'],
        ]);

        $plan = new Plan([
            'monthly_price' => Money::toPaisa($data['monthly_price']),
            'yearly_discount_percent' => $data['yearly_discount_percent'] ?? null,
            'yearly_price_override' => isset($data['yearly_price_override']) ? Money::toPaisa($data['yearly_price_override']) : null,
            'six_month_discount_percent' => $data['six_month_discount_percent'] ?? null,
            'six_month_price_override' => isset($data['six_month_price_override']) ? Money::toPaisa($data['six_month_price_override']) : null,
        ]);

        return response()->json([
            'yearly_paisa' => $pricing->yearlyPrice($plan),
            'yearly' => Money::format($pricing->yearlyPrice($plan), null, false),
            'per_month' => Money::format($pricing->effectiveMonthlyOnYearly($plan), null, false),
            'savings_percent' => $pricing->savingsPercent($plan),
            'six_month_paisa' => $pricing->sixMonthPrice($plan),
            'six_month' => Money::format($pricing->sixMonthPrice($plan), null, false),
            'six_month_per_month' => Money::format($pricing->effectiveMonthly($plan, BillingCycle::SixMonths), null, false),
            'six_month_savings_percent' => $pricing->savingsPercent($plan, BillingCycle::SixMonths),
        ]);
    }
}
