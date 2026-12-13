<?php

namespace App\Services\Credit;

use App\Enums\LedgerType;
use App\Models\CreditCustomer;
use App\Models\Shop;
use App\Services\PosterService;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * মাসিক বিবরণী (§8.10): the shop, the customer, every order and payment in the month with
 * the running balance, and the total owed. mPDF with Hind Siliguri embedded.
 */
class StatementPdf
{
    public function __construct(private CreditLedger $ledger, private PosterService $poster) {}

    public function render(Shop $shop, CreditCustomer $customer, CarbonImmutable $month): string
    {
        $from = $month->startOfMonth();
        $to = $from->addMonth();
        $opening = $this->ledger->openingBalance($customer, $from);
        $rows = $this->ledger->statement($customer, $from, $to);
        $locale = app()->getLocale();
        $money = fn (int $p) => Money::format($p, $locale);
        $date = fn ($d) => $locale === 'bn' ? Money::bnDigits($d->format('d/m/Y')) : $d->format('d/m/Y');

        $charges = $rows->filter(fn ($r) => $r['entry']->amount > 0)->sum(fn ($r) => $r['entry']->amount);
        $payments = -$rows->filter(fn ($r) => $r['entry']->amount < 0)->sum(fn ($r) => $r['entry']->amount);
        $closing = $opening + $rows->sum(fn ($r) => $r['entry']->amount);

        $body = $rows->map(function ($r) use ($money, $date) {
            $e = $r['entry'];
            $what = match ($e->type) {
                LedgerType::Charge => $e->order ? __('credit.statement.order', ['token' => Money::bnDigits((string) $e->order->token_no)]) : __('credit.types.charge'),
                LedgerType::Payment => __('credit.types.payment').($e->method ? ' ('.__('credit.methods.'.$e->method).')' : ''),
                LedgerType::Adjustment => __('credit.types.adjustment'),
            };

            if ($e->note && $e->type !== LedgerType::Charge) {
                $what .= ' — '.$e->note;
            }

            return '<tr>'
                .'<td>'.$date($e->occurred_at).'</td>'
                .'<td>'.e($what).'</td>'
                .'<td class="n">'.($e->amount > 0 ? $money($e->amount) : '').'</td>'
                .'<td class="n">'.($e->amount < 0 ? $money(-$e->amount) : '').'</td>'
                .'<td class="n">'.$money($r['balance']).'</td>'
                .'</tr>';
        })->implode('');

        if ($body === '') {
            $body = '<tr><td colspan="5" style="text-align:center;color:#777">'.e(__('credit.statement.empty')).'</td></tr>';
        }

        $monthName = __('credit.months.'.$from->month).' '.($locale === 'bn' ? Money::bnDigits((string) $from->year) : $from->year);

        $html = '
        <style>
            body { font-family: hindsiliguri; font-size: 11pt; }
            table.l { width: 100%; border-collapse: collapse; margin-top: 4mm; }
            table.l th { background: #f1f5f9; text-align: left; padding: 2mm; border-bottom: 0.3mm solid #94a3b8; }
            table.l td { padding: 1.6mm 2mm; border-bottom: 0.2mm solid #e2e8f0; }
            .n { text-align: right; }
            .sum td { padding: 1mm 2mm; }
        </style>
        <table style="width:100%"><tr>
            <td><div style="font-size:18pt;font-weight:bold">'.e($shop->name).'</div>
                <div style="color:#555">'.e((string) $shop->address).' '.e((string) $shop->phone).'</div></td>
            <td style="text-align:right"><div style="font-size:14pt;font-weight:bold">'.e(__('credit.statement.title')).'</div>
                <div>'.e($monthName).'</div></td>
        </tr></table>
        <div style="margin-top:5mm;padding:3mm;background:#f8fafc">
            <b>'.e($customer->name).'</b>'.($customer->organization ? ' — '.e($customer->organization) : '').'<br>'
            .e(__('credit.statement.phone')).': '.e($customer->phone).'
        </div>
        <table class="l">
            <thead><tr>
                <th>'.e(__('credit.statement.date')).'</th>
                <th>'.e(__('credit.statement.details')).'</th>
                <th class="n">'.e(__('credit.statement.charge')).'</th>
                <th class="n">'.e(__('credit.statement.paid')).'</th>
                <th class="n">'.e(__('credit.statement.balance')).'</th>
            </tr></thead>
            <tbody>
                <tr><td></td><td>'.e(__('credit.statement.opening')).'</td><td></td><td></td><td class="n">'.$money($opening).'</td></tr>
                '.$body.'
            </tbody>
        </table>
        <table class="sum" style="width:60%;margin-left:40%;margin-top:5mm">
            <tr><td>'.e(__('credit.statement.month_charges')).'</td><td class="n">'.$money($charges).'</td></tr>
            <tr><td>'.e(__('credit.statement.month_payments')).'</td><td class="n">'.$money($payments).'</td></tr>
            <tr><td style="font-size:13pt"><b>'.e(__('credit.statement.total_due')).'</b></td><td class="n" style="font-size:13pt"><b>'.$money($closing).'</b></td></tr>
        </table>
        <div style="margin-top:12mm;color:#888;font-size:9pt">'.e(__('credit.statement.footer', ['date' => $date(now())])).'</div>';

        $mpdf = $this->poster->mpdf('A4');
        $mpdf->SetTitle(__('credit.statement.title').' — '.$customer->name);
        $mpdf->WriteHTML(PosterService::clearDigits($html));

        return $mpdf->Output('', 'S');
    }
}
