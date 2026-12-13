<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\LedgerType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Credit\CreditCustomerRequest;
use App\Http\Requests\Credit\LedgerPaymentRequest;
use App\Models\CreditCustomer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Services\Credit\CreditLedger;
use App\Services\Credit\StatementPdf;
use App\Support\CurrentShop;
use App\Support\Money;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** বাকির খাতা (§8.10): customer list, ledger, payments, monthly statement PDF. */
class CreditController extends Controller
{
    public function __construct(private CreditLedger $ledger, private CurrentShop $current) {}

    public function index(Request $request): Response
    {
        $this->authorize('work', $this->current->get());
        $search = trim((string) $request->query('q'));

        $customers = CreditCustomer::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('organization', 'like', "%{$search}%")
                ->orWhere('phone', 'like', '%'.(Phone::normalize($search) ?: $search).'%')))
            ->orderByDesc('balance')
            ->orderBy('name')
            ->limit(300)
            ->get();

        $monthStart = now()->startOfMonth();

        return Inertia::render('dashboard/Credit', [
            'customers' => $customers->map(fn (CreditCustomer $c) => $this->customer($c) + [
                'owing_since' => $this->ledger->owingSince($c)?->toIso8601String(),
            ])->values(),
            'totals' => [
                'due' => Money::format((int) CreditCustomer::query()->where('balance', '>', 0)->sum('balance')),
                'collected_this_month' => Money::format(-(int) LedgerEntry::query()
                    ->where('type', LedgerType::Payment)
                    ->where('occurred_at', '>=', $monthStart)
                    ->sum('amount')),
            ],
            'q' => $search,
        ]);
    }

    /** Lookup for the "বাকিতে" picker on the order card. */
    public function search(Request $request): JsonResponse
    {
        $this->authorize('work', $this->current->get());
        $q = trim((string) $request->query('q'));
        $phone = Phone::normalize($q);

        $customers = CreditCustomer::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('organization', 'like', "%{$q}%")
                ->when($phone, fn ($w) => $w->orWhere('phone', 'like', "%{$phone}%"))))
            ->orderBy('name')
            ->limit(10)
            ->get();

        return response()->json($customers->map(fn (CreditCustomer $c) => $this->customer($c))->values());
    }

    /**
     * People who ordered before but are not in the credit book yet ("বাকিতে" dialog):
     * name and mobile from their latest order, so one tap adds them.
     */
    public function orderCustomers(Request $request): JsonResponse
    {
        $this->authorize('work', $this->current->get());
        $q = trim((string) $request->query('q'));
        $phone = Phone::normalize($q);

        $rows = Order::query()
            ->whereNotNull('customer_phone')->where('customer_phone', '!=', '')
            ->whereNotIn('customer_phone', CreditCustomer::query()->select('phone'))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('customer_name', 'like', "%{$q}%")
                ->when($phone, fn ($w) => $w->orWhere('customer_phone', 'like', "%{$phone}%"))))
            ->selectRaw('customer_phone, max(id) as last_id')
            ->groupBy('customer_phone')
            ->orderByDesc('last_id')
            ->limit(5)
            ->get();

        $names = Order::query()->whereIn('id', $rows->pluck('last_id'))->pluck('customer_name', 'id');

        return response()->json($rows->map(fn ($r) => [
            'name' => $names[$r->last_id] ?? null,
            'phone' => $r->customer_phone,
        ])->values());
    }

    public function store(CreditCustomerRequest $request): RedirectResponse
    {
        $customer = CreditCustomer::create($this->fields($request->validated()));

        return to_route('dashboard.credit.show', $customer);
    }

    public function show(Request $request, CreditCustomer $customer): Response
    {
        $this->authorize('view', $customer);

        $rows = $this->ledger->statement($customer)->reverse()->take(500)->values();

        return Inertia::render('dashboard/CreditCustomer', [
            'customer' => $this->customer($customer) + [
                'owing_since' => $this->ledger->owingSince($customer)?->toIso8601String(),
                'credit_limit_value' => $customer->credit_limit !== null ? $customer->credit_limit / 100 : null,
            ],
            'entries' => $rows->map(fn (array $r) => [
                'id' => $r['entry']->id,
                'type' => $r['entry']->type->value,
                'amount' => $r['entry']->amount,
                'amount_display' => Money::format(abs($r['entry']->amount)),
                'balance_display' => Money::format($r['balance']),
                'method' => $r['entry']->method,
                'note' => $r['entry']->note,
                'order' => $r['entry']->order ? ['id' => $r['entry']->order->id, 'token_no' => $r['entry']->order->token_no] : null,
                'occurred_at' => $r['entry']->occurred_at->toIso8601String(),
                'deletable' => ! ($r['entry']->type === LedgerType::Charge && $r['entry']->order_id),
            ]),
            'months' => $this->months($customer),
        ]);
    }

    public function update(CreditCustomerRequest $request, CreditCustomer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);
        $customer->fill($this->fields($request->validated()))->save();

        return back();
    }

    public function destroy(CreditCustomer $customer): RedirectResponse
    {
        $this->authorize('delete', $customer);
        abort_if($customer->balance !== 0, 422, __('ui.credit.delete_blocked'));

        Order::query()->where('credit_customer_id', $customer->id)->update(['credit_customer_id' => null]);
        $customer->delete();

        return to_route('dashboard.credit');
    }

    public function payment(LedgerPaymentRequest $request, CreditCustomer $customer): RedirectResponse
    {
        $data = $request->validated();
        $this->ledger->payment(
            $customer,
            Money::toPaisa($data['amount']),
            $data['method'],
            isset($data['date']) && ! CarbonImmutable::parse($data['date'])->isToday()
                ? CarbonImmutable::parse($data['date'])->setTime(12, 0)
                : now(),
            $data['note'] ?? null,
            $request->user(),
        );

        return back();
    }

    public function adjustment(Request $request, CreditCustomer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'not_in:0', 'between:-10000000,10000000'],
            'note' => ['required', 'string', 'max:255'],
        ]);

        $this->ledger->adjustment($customer, Money::toPaisa($data['amount']), $data['note'], $request->user());

        return back();
    }

    public function destroyEntry(LedgerEntry $entry): RedirectResponse
    {
        $customer = CreditCustomer::withoutGlobalScopes()->findOrFail($entry->credit_customer_id);
        $this->authorize('update', $customer);
        $this->ledger->deleteEntry($entry);

        return back();
    }

    public function statement(CreditCustomer $customer, string $month, StatementPdf $pdf): HttpResponse
    {
        $this->authorize('view', $customer);
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month), 404);

        $date = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
        $name = 'statement-'.$customer->phone.'-'.$month.'.pdf';

        return response($pdf->render($this->current->get(), $customer, $date), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => (request()->boolean('download') ? 'attachment' : 'inline').'; filename="'.$name.'"',
        ]);
    }

    private function customer(CreditCustomer $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'phone' => $c->phone,
            'organization' => $c->organization,
            'note' => $c->note,
            'balance' => $c->balance,
            'balance_display' => Money::format($c->balance),
            'credit_limit' => $c->credit_limit,
            'credit_limit_display' => $c->credit_limit !== null ? Money::format($c->credit_limit) : null,
            'over_limit' => $this->ledger->isOverLimit($c),
        ];
    }

    private function fields(array $data): array
    {
        $data['credit_limit'] = isset($data['credit_limit']) && $data['credit_limit'] !== '' ? Money::toPaisa($data['credit_limit']) : null;

        return $data;
    }

    /** Months that have entries, newest first, for the statement picker. */
    private function months(CreditCustomer $customer): array
    {
        $first = LedgerEntry::query()->where('credit_customer_id', $customer->id)->min('occurred_at');
        $start = CarbonImmutable::parse($first ?? now())->startOfMonth();
        $months = [];

        for ($m = now()->toImmutable()->startOfMonth(); $m->gte($start) && count($months) < 24; $m = $m->subMonth()) {
            $months[] = ['value' => $m->format('Y-m'), 'label' => __('credit.months.'.$m->month).' '.$m->year];
        }

        return $months;
    }
}
