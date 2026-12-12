<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\CheckoutService;
use App\Services\Billing\InvoiceService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** All payments; manual ones approved or rejected after checking the TrxID (§11.5). */
class PaymentController extends Controller
{
    public function __construct(private CheckoutService $checkout) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'pending');
        $locale = app()->getLocale();

        $payments = Payment::withoutGlobalScopes()->with(['shop:id,name,slug', 'plan', 'coupon:id,code', 'approver:id,name', 'invoice'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(50)->withQueryString();

        return Inertia::render('admin/Payments', [
            'payments' => $payments->getCollection()->map(fn (Payment $p) => [
                'id' => $p->id,
                'date' => $p->created_at->toIso8601String(),
                'shop' => $p->shop ? ['id' => $p->shop->id, 'name' => $p->shop->name] : null,
                'plan' => $p->plan?->name[$locale] ?? null,
                'cycle' => $p->billing_cycle?->value,
                'amount' => Money::format($p->amount, $locale),
                'discount' => $p->discount > 0 ? Money::format($p->discount, $locale) : null,
                'coupon' => $p->coupon?->code,
                'gateway' => $p->gateway->value,
                'status' => $p->status->value,
                'transaction_id' => $p->transaction_id,
                'sender_number' => $p->sender_number,
                'rejected_reason' => $p->rejected_reason,
                'approver' => $p->approver?->name,
                'invoice_url' => $p->invoice ? route('admin.payments.invoice', $p->invoice) : null,
            ]),
            'links' => ['prev' => $payments->previousPageUrl(), 'next' => $payments->nextPageUrl()],
            'status' => $status,
        ]);
    }

    public function approve(Request $request, Payment $payment): RedirectResponse
    {
        $this->checkout->approve($payment, $request->user());

        return back();
    }

    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        $this->checkout->reject($payment, $request->user(), $reason);

        return back();
    }

    public function invoice(Invoice $invoice, InvoiceService $invoices): HttpResponse
    {
        return response($invoices->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$invoice->number.'.pdf"',
        ]);
    }

    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        $this->checkout->markRefunded($payment, $request->user());

        return back();
    }
}
