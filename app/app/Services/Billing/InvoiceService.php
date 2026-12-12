<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Files\FileStore;
use App\Services\PosterService;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Invoices for paid subscription payments (§10.4): number DP-2026-000123 (running per
 * year), plan, period, price, discount, total; PDF in Bangla or English with mPDF.
 */
class InvoiceService
{
    public function __construct(private FileStore $files, private PosterService $poster) {}

    public function create(Payment $payment, CarbonInterface $start, CarbonInterface $end): Invoice
    {
        return DB::transaction(function () use ($payment, $start, $end) {
            $year = now()->year;
            $prefix = "DP-{$year}-";
            $last = Invoice::withoutGlobalScopes()->where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');
            $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

            return Invoice::withoutGlobalScopes()->create([
                'shop_id' => $payment->shop_id,
                'payment_id' => $payment->id,
                'number' => $prefix.str_pad((string) $next, 6, '0', STR_PAD_LEFT),
                'period_start' => $start,
                'period_end' => $end,
                'subtotal' => $payment->subtotal ?: $payment->amount,
                'discount' => $payment->discount,
                'total' => $payment->amount,
            ]);
        });
    }

    /** The PDF bytes; made once and kept in private storage. */
    public function pdf(Invoice $invoice): string
    {
        if ($invoice->pdf_path && $this->files->exists($invoice->pdf_path)) {
            return (string) $this->files->disk()->get($invoice->pdf_path);
        }

        $bytes = $this->render($invoice);
        $path = "billing/{$invoice->shop_id}/invoices/{$invoice->number}.pdf";
        $this->files->put($path, $bytes);
        $invoice->forceFill(['pdf_path' => $path])->save();

        return $bytes;
    }

    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing(['payment.plan', 'payment.coupon', 'shop']);
        $payment = $invoice->payment;
        $shop = $invoice->shop;
        $locale = app()->getLocale();
        $money = fn (int $p) => Money::format($p, $locale);
        $digits = fn (string $s) => $locale === 'bn' ? Money::bnDigits($s) : $s;
        $date = fn (CarbonInterface $d) => $digits($d->timezone(config('app.timezone'))->format('d/m/Y'));
        $plan = $payment->plan ? ($payment->plan->name[$locale] ?? $payment->plan->slug) : '—';
        $cycle = __('billing.cycles.'.($payment->billing_cycle?->value ?? 'monthly'));
        $method = __('billing.gateways.'.$payment->gateway->value);

        $rows = '<tr><td>'.e(__('billing.invoice.item', ['plan' => $plan, 'cycle' => $cycle])).'<br><small>'
            .e(__('billing.invoice.period', ['from' => $date($invoice->period_start), 'to' => $date($invoice->period_end)])).'</small></td>'
            .'<td class="n">'.$money($invoice->subtotal).'</td></tr>';

        if ($invoice->discount > 0) {
            $rows .= '<tr><td>'.e(__('billing.invoice.discount')).($payment->coupon ? ' ('.e($payment->coupon->code).')' : '').'</td>'
                .'<td class="n">− '.$money($invoice->discount).'</td></tr>';
        }

        $html = '<style>
            body { font-family: hindsiliguri; font-size: 11pt; color: #222; }
            h1 { font-size: 20pt; margin: 0; color: #0f766e; }
            table.items { width: 100%; border-collapse: collapse; margin-top: 18px; }
            table.items th, table.items td { border-bottom: 1px solid #ddd; padding: 8px 4px; text-align: left; }
            .n { text-align: right; }
            .total td { font-weight: bold; font-size: 13pt; border-bottom: 2px solid #0f766e; }
            .muted { color: #666; font-size: 9pt; }
            .paid { color: #0f766e; font-weight: bold; font-size: 14pt; }
        </style>'
            .'<table width="100%"><tr><td><h1>DokanPrint</h1><span class="muted">'.e(__('billing.invoice.title')).'</span></td>'
            .'<td class="n"><b>'.e($invoice->number).'</b><br>'.e(__('billing.invoice.date')).': '.$date($invoice->created_at).'</td></tr></table>'
            .'<p><b>'.e(__('billing.invoice.billed_to')).':</b> '.e($shop->name).'<br>'
            .e((string) $shop->address).($shop->phone ? '<br>'.e($digits($shop->phone)) : '').'</p>'
            .'<table class="items"><tr><th>'.e(__('billing.invoice.description')).'</th><th class="n">'.e(__('billing.invoice.amount')).'</th></tr>'
            .$rows
            .'<tr class="total"><td>'.e(__('billing.invoice.total')).'</td><td class="n">'.$money($invoice->total).'</td></tr></table>'
            .'<p>'.e(__('billing.invoice.paid_by', ['method' => $method])).($payment->transaction_id ? ' · TrxID: '.e($payment->transaction_id) : '')
            .($payment->paid_at ? ' · '.$date($payment->paid_at) : '').'</p>'
            .'<p class="paid">'.e(__('billing.invoice.paid')).'</p>';

        $mpdf = $this->poster->mpdf();
        $mpdf->SetTitle($invoice->number);
        $mpdf->WriteHTML(PosterService::clearDigits($html));

        return $mpdf->Output('', 'S');
    }
}
