<?php

namespace App\Services\Reports;

use App\Enums\ItemType;
use App\Enums\LedgerType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\CreditCustomer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\PageRange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * রিপোর্ট (§8.8) for the current shop: orders, income, pages and passport sheets in a
 * date range, income per service, orders per hour of day, and the credit book (§8.10).
 * Cancelled orders and items merged into another item are left out. All in paisa.
 */
class ShopReport
{
    /**
     * @return array{
     *     orders: int, income: int, paid: int, credit: int, unpaid: int,
     *     bw_pages: int, color_pages: int, photo_sheets: int,
     *     services: array<int, array{key: string, name: string|null, income: int, count: int}>,
     *     hours: array<int, int>, credit_due: int, credit_collected: int
     * }
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $orders = $this->orders($from, $to)->get(['id', 'total', 'paid_amount', 'payment_status', 'created_at']);
        $items = $this->items($orders->pluck('id'));

        $hours = array_fill(0, 24, 0);
        foreach ($orders as $order) {
            $hours[(int) $order->created_at->timezone(config('app.timezone'))->format('G')]++;
        }

        $due = fn (PaymentStatus $s) => (int) $orders->where('payment_status', $s)->sum(fn (Order $o) => $o->amountDue());
        $pages = fn (bool $color) => (int) $items
            ->filter(fn (OrderItem $i) => in_array($i->type, [ItemType::Document, ItemType::NidCopy], true) && (bool) $i->color === $color)
            ->sum(fn (OrderItem $i) => (PageRange::count($i->page_range, $i->page_count) ?? 0) * max(1, $i->copies));

        return [
            'orders' => $orders->count(),
            'income' => (int) $orders->sum('total'),
            'paid' => (int) $orders->sum(fn (Order $o) => $o->amountReceived()),
            'credit' => $due(PaymentStatus::Credit),
            'unpaid' => $due(PaymentStatus::Unpaid),
            'bw_pages' => $pages(false),
            'color_pages' => $pages(true),
            'photo_sheets' => (int) $items->where('type', ItemType::PhotoSheet)
                ->sum(fn (OrderItem $i) => max(1, (int) ($i->paper_layout['sheets'] ?? $i->sheet_copies ?? 1))),
            'services' => $this->services($items),
            'hours' => $hours,
            'credit_due' => (int) CreditCustomer::query()->where('balance', '>', 0)->sum('balance'),
            'credit_collected' => -(int) LedgerEntry::query()
                ->where('type', LedgerType::Payment)
                ->whereBetween('occurred_at', [$from, $to])
                ->sum('amount'),
        ];
    }

    /** One CSV row per order in the range, for the spreadsheet export. */
    public function orderRows(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->orders($from, $to)
            ->withCount('items')
            ->orderBy('id')
            ->get(['id', 'token_no', 'token_date', 'customer_name', 'customer_phone', 'status', 'payment_status', 'payment_method', 'source', 'total', 'paid_amount', 'created_at']);
    }

    private function orders(CarbonImmutable $from, CarbonImmutable $to)
    {
        return Order::query()
            ->where('status', '!=', OrderStatus::Cancelled)
            ->whereBetween('created_at', [$from, $to]);
    }

    /** @param  Collection<int, int>  $orderIds */
    private function items(Collection $orderIds): Collection
    {
        if ($orderIds->isEmpty()) {
            return collect();
        }

        return $orderIds->chunk(500)->flatMap(fn (Collection $ids) => OrderItem::query()
            ->with('shopService:id,name')
            ->whereIn('order_id', $ids)
            ->whereNull('combined_into_id')
            ->get(['id', 'order_id', 'type', 'color', 'copies', 'page_range', 'page_count', 'paper_layout', 'sheet_copies', 'shop_service_id', 'line_total']));
    }

    /**
     * Income per kind of work, most first. Documents split into black & white and
     * colour; manual services by their own name.
     *
     * @return array<int, array{key: string, name: string|null, income: int, count: int}>
     */
    private function services(Collection $items): array
    {
        return $items
            ->groupBy(fn (OrderItem $i) => match ($i->type) {
                ItemType::Document => $i->color ? 'color' : 'bw',
                ItemType::PhotoSheet => 'photo',
                ItemType::NidCopy => 'nid',
                ItemType::ManualService => 'service:'.($i->shop_service_id ?? 0),
            })
            ->map(fn (Collection $group, string $key) => [
                'key' => str_starts_with($key, 'service:') ? 'service' : $key,
                'name' => str_starts_with($key, 'service:') ? $group->first()->shopService?->name : null,
                'income' => (int) $group->sum('line_total'),
                'count' => $group->count(),
            ])
            ->sortByDesc('income')
            ->values()
            ->all();
    }
}
