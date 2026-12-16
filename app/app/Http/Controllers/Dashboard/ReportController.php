<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Billing\Entitlements;
use App\Services\Reports\ShopReport;
use App\Support\CurrentShop;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * রিপোর্ট (§8.8), owner only. "Basic" plans see today / this week / this month totals;
 * "full" plans also get a custom date range, income per service, the hourly chart and
 * the CSV export (§10.2).
 */
class ReportController extends Controller
{
    public const PERIODS = ['today', 'week', 'month', 'custom'];

    public function __construct(
        private CurrentShop $current,
        private ShopReport $report,
        private Entitlements $entitlements,
    ) {}

    public function index(Request $request): Response
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);

        $full = $this->isFull();
        [$period, $from, $to] = $this->range($request, $full);
        $data = $this->report->build($from, $to);
        $money = fn (int $paisa) => Money::format($paisa, null, false);

        return Inertia::render('dashboard/Reports', [
            'full' => $full,
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'summary' => [
                'orders' => $data['orders'],
                'income' => $money($data['income']),
                'paid' => $money($data['paid']),
                'credit' => $money($data['credit']),
                'unpaid' => $money($data['unpaid']),
                'bw_pages' => $data['bw_pages'],
                'color_pages' => $data['color_pages'],
                'photo_sheets' => $data['photo_sheets'],
                'credit_due' => $money($data['credit_due']),
                'credit_collected' => $money($data['credit_collected']),
            ],
            'services' => $full ? collect($data['services'])->map(fn (array $s) => $s + [
                'income_display' => $money($s['income']),
                'share' => $data['income'] > 0 ? round($s['income'] * 100 / max(1, collect($data['services'])->sum('income'))) : 0,
            ])->all() : null,
            'hours' => $full ? $data['hours'] : null,
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);
        abort_unless($this->isFull(), 403);

        [, $from, $to] = $this->range($request, true);
        $rows = $this->report->orderRows($from, $to);
        $name = 'report-'.$shop->slug.'-'.$from->toDateString().'-'.$to->toDateString().'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads Bangla names as UTF-8
            fputcsv($out, ['token', 'date', 'time', 'customer', 'phone', 'items', 'total_taka', 'payment', 'method', 'status', 'source', 'received_taka']);

            foreach ($rows as $o) {
                $at = $o->created_at->timezone(config('app.timezone'));
                fputcsv($out, [
                    $o->token_no, $at->toDateString(), $at->format('H:i'), $this->text($o->customer_name), $this->text($o->customer_phone),
                    $o->items_count, number_format($o->total / 100, 2, '.', ''), $o->payment_status->value,
                    $o->payment_method, $o->status->value, $o->source->value,
                    number_format($o->amountReceived() / 100, 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Typed by customers: a leading = + - @ would run as a formula in Excel, so it is quoted. */
    private function text(?string $value): ?string
    {
        return $value !== null && preg_match('/^\s*[=+\-@]|^[\t\r\n]/', $value) ? "'".$value : $value;
    }

    private function isFull(): bool
    {
        return $this->entitlements->plan($this->current->get())->featureValue('reports') === 'full';
    }

    /**
     * The chosen period in the app's timezone (Asia/Dhaka). The week starts on Saturday,
     * as in Bangladesh. A custom range is at most a year and only on full plans.
     *
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    private function range(Request $request, bool $full): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        $period = in_array($request->query('period'), self::PERIODS, true) ? $request->query('period') : 'today';

        if ($period === 'custom' && $full) {
            $from = $this->date($request->query('from')) ?? $now->startOfMonth();
            $to = $this->date($request->query('to')) ?? $now;

            if ($from->greaterThan($to)) {
                [$from, $to] = [$to, $from];
            }

            if ($from->diffInDays($to) > 366) {
                $from = $to->subDays(366);
            }

            return ['custom', $from->startOfDay(), $to->endOfDay()];
        }

        return match ($period) {
            'week' => ['week', $now->startOfWeek(CarbonImmutable::SATURDAY), $now->endOfDay()],
            'month' => ['month', $now->startOfMonth(), $now->endOfDay()],
            default => ['today', $now->startOfDay(), $now->endOfDay()],
        };
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value, config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }
}
