<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\PaymentGatewayType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\CheckoutRequest;
use App\Http\Requests\Billing\ManualPaymentRequest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Services\Billing\BillingSummary;
use App\Services\Billing\CheckoutService;
use App\Services\Billing\Gateways\PaymentGateways;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PlanPricing;
use App\Services\Referrals\ReferralService;
use App\Support\CurrentShop;
use App\Support\Money;
use App\Support\Presenters\PlanPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/**
 * Owner billing page (§8.9): plan, end date, this month's orders against the limit,
 * changing plan (monthly ↔ yearly, up/down), paying, payment history and invoices,
 * and the referral link (§10.5). Staff see it read-only.
 */
class BillingController extends Controller
{
    public function __construct(private CurrentShop $current, private CheckoutService $checkout) {}

    public function index(Request $request, BillingSummary $summary, PlanPricing $pricing, PaymentGateways $gateways, ReferralService $referrals): Response
    {
        $shop = $this->current->get();
        $locale = app()->getLocale();
        $currentPlanId = $shop->subscription?->plan_id;

        $plans = Plan::query()->with('features')->where('is_active', true)
            ->where(fn ($q) => $q->where('is_visible', true)->orWhere('id', $currentPlanId))
            ->orderBy('sort_order')->get()
            ->map(fn (Plan $p) => PlanPresenter::plan($p, $pricing, $locale));

        $payments = $shop->payments()->with(['plan', 'invoice'])->latest('id')->limit(50)->get()
            ->map(fn (Payment $p) => [
                'id' => $p->id,
                'date' => $p->created_at->toIso8601String(),
                'plan' => $p->plan ? ($p->plan->name[$locale] ?? $p->plan->slug) : null,
                'cycle' => $p->billing_cycle?->value,
                'amount' => $p->amount,
                'amount_display' => Money::format($p->amount, $locale),
                'gateway' => $p->gateway->value,
                'status' => $p->status->value,
                'transaction_id' => $p->transaction_id,
                'rejected_reason' => $p->rejected_reason,
                'invoice' => $p->invoice ? ['number' => $p->invoice->number, 'url' => route('billing.invoice', $p->invoice)] : null,
            ]);

        return Inertia::render('dashboard/Billing', [
            'canManage' => $request->user()->can('manage', $shop),
            'summary' => $summary->forShop($shop),
            'currentPlanId' => $currentPlanId,
            'currentCycle' => $shop->subscription?->billing_cycle?->value ?? 'monthly',
            'plans' => $plans,
            'payments' => $payments,
            'manual' => [
                'bkash' => Setting::get('manual_bkash_number'),
                'nagad' => Setting::get('manual_nagad_number'),
            ],
            'online' => array_map(fn ($g) => $g->type()->value, $gateways->available()),
            'referral' => $referrals->enabled() ? [
                'code' => $shop->referral_code,
                'link' => route('referral.link', $shop->referral_code),
                'reward_days' => (int) Setting::get('referral_reward_days_referrer'),
                'stats' => $referrals->stats($shop),
            ] : null,
        ]);
    }

    /** Live price with coupon for the checkout box. */
    public function quote(CheckoutRequest $request): JsonResponse
    {
        $quote = $this->checkout->quote($this->current->get(), $request->plan(), $request->cycle(), $request->input('coupon'));
        $locale = app()->getLocale();

        return response()->json([
            'subtotal' => Money::format($quote->subtotal, $locale),
            'discount' => $quote->discount > 0 ? Money::format($quote->discount, $locale) : null,
            'total' => Money::format($quote->total(), $locale),
            'total_paisa' => $quote->total(),
        ]);
    }

    public function manual(ManualPaymentRequest $request): RedirectResponse
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);

        $quote = $this->checkout->quote($shop, $request->plan(), $request->cycle(), $request->input('coupon'));
        $payment = $this->checkout->submitManual(
            $shop,
            $quote,
            PaymentGatewayType::from($request->string('gateway')),
            $request->string('transaction_id'),
            $request->string('sender_number'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __($payment->status->value === 'paid' ? 'billing.paid_now' : 'billing.manual_submitted'),
        ]);

        return back();
    }

    /** Online payment: create the payment and send the owner to the gateway's page. */
    public function online(CheckoutRequest $request, PaymentGateways $gateways): HttpResponse
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);
        $gateway = $gateways->get((string) $request->input('gateway', 'sslcommerz'));
        abort_unless($gateway?->isConfigured(), 422, __('billing.online_unavailable'));

        $quote = $this->checkout->quote($shop, $request->plan(), $request->cycle(), $request->input('coupon'));

        if ($quote->total() === 0) {
            $this->checkout->complete($this->checkout->create($shop, $quote, PaymentGatewayType::Coupon));
            Inertia::flash('toast', ['type' => 'success', 'message' => __('billing.paid_now')]);

            return back();
        }

        $payment = $this->checkout->create($shop, $quote, $gateway->type());

        try {
            return Inertia::location($gateway->start($payment));
        } catch (Throwable $e) {
            report($e);
            $payment->forceFill(['status' => 'failed', 'rejected_reason' => 'gateway_error'])->save();
            Inertia::flash('toast', ['type' => 'error', 'message' => __('billing.online_failed')]);

            return back();
        }
    }

    public function invoice(Invoice $invoice, InvoiceService $invoices): HttpResponse
    {
        return response($invoices->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$invoice->number.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
