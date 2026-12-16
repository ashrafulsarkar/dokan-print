<?php

namespace App\Services\Credit;

use App\Enums\LedgerType;
use App\Enums\PaymentStatus;
use App\Models\CreditCustomer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\User;
use App\Services\SignalService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * বাকির খাতা (§8.10). The ledger is the truth: a charge is +, a payment is −, and
 * credit_customers.balance is only a cache of the sum, rebuilt after every change.
 */
class CreditLedger
{
    public function __construct(private SignalService $signals) {}

    /**
     * Put an order "on credit" (বাকিতে): one charge entry for what is still due. Never blocks
     * over the limit; the caller shows a warning (§8.10 "আটকাবে না").
     *
     * @return array{entry: LedgerEntry, over_limit: bool}
     */
    public function chargeOrder(Order $order, CreditCustomer $customer, ?User $by): array
    {
        if ($customer->shop_id !== $order->shop_id) {
            throw ValidationException::withMessages(['credit_customer_id' => __('validation.exists', ['attribute' => 'customer'])]);
        }

        $entry = DB::transaction(function () use ($order, $customer, $by) {
            // Moving an order from one customer to another removes the old charge.
            $this->removeOrderCharge($order);

            // "Paid" was a mistake then: the whole order goes on credit.
            if ($order->payment_status === PaymentStatus::Paid) {
                $order->forceFill(['payment_status' => PaymentStatus::Unpaid, 'paid_amount' => 0]);
            }

            $entry = LedgerEntry::create([
                'shop_id' => $order->shop_id,
                'credit_customer_id' => $customer->id,
                'type' => LedgerType::Charge,
                'order_id' => $order->id,
                'amount' => $order->amountDue(),
                'note' => __('credit.order_note', ['token' => $order->token_no]),
                'created_by' => $by?->id,
                'occurred_at' => now(),
            ]);

            $order->forceFill([
                'payment_status' => PaymentStatus::Credit,
                'payment_method' => 'credit',
                'credit_customer_id' => $customer->id,
                'paid_at' => null,
            ])->save();

            $this->recalculate($customer);

            return $entry;
        });

        $this->signals->bump($order->shop);
        $customer->refresh();

        return ['entry' => $entry, 'over_limit' => $this->isOverLimit($customer)];
    }

    /** Take an order back off credit (marked paid in cash instead, or cancelled). */
    public function removeOrderCharge(Order $order): void
    {
        $entries = LedgerEntry::withoutGlobalScopes()
            ->where('order_id', $order->id)
            ->where('type', LedgerType::Charge)
            ->get();

        foreach ($entries as $entry) {
            $customer = CreditCustomer::withoutGlobalScopes()->find($entry->credit_customer_id);
            $entry->delete();

            if ($customer) {
                $this->recalculate($customer);
            }
        }

        if ($order->payment_status === PaymentStatus::Credit) {
            $order->forceFill(['payment_status' => PaymentStatus::Unpaid, 'credit_customer_id' => null])->save();
        }
    }

    /** Keep the charge equal to what is due when the price changes after "বাকিতে". */
    public function syncOrder(Order $order): void
    {
        if ($order->payment_status !== PaymentStatus::Credit) {
            return;
        }

        $entry = LedgerEntry::withoutGlobalScopes()
            ->where('order_id', $order->id)
            ->where('type', LedgerType::Charge)
            ->first();

        if ($entry && $entry->amount !== $order->amountDue()) {
            $entry->forceFill(['amount' => $order->amountDue()])->save();
            $this->recalculate(CreditCustomer::withoutGlobalScopes()->findOrFail($entry->credit_customer_id));
        }
    }

    /** টাকা জমা — partial payments are fine; paying more than owed leaves an advance (negative). */
    public function payment(CreditCustomer $customer, int $amount, ?string $method, ?CarbonInterface $at, ?string $note, ?User $by): LedgerEntry
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('validation.gt.numeric', ['attribute' => 'amount', 'value' => 0])]);
        }

        return DB::transaction(function () use ($customer, $amount, $method, $at, $note, $by) {
            $entry = LedgerEntry::create([
                'shop_id' => $customer->shop_id,
                'credit_customer_id' => $customer->id,
                'type' => LedgerType::Payment,
                'amount' => -$amount,
                'method' => $method,
                'note' => $note,
                'created_by' => $by?->id,
                'occurred_at' => $at ?? now(),
            ]);

            $this->recalculate($customer);

            return $entry;
        });
    }

    /** Manual correction, + adds to what is owed, − reduces it. */
    public function adjustment(CreditCustomer $customer, int $amount, ?string $note, ?User $by): LedgerEntry
    {
        return DB::transaction(function () use ($customer, $amount, $note, $by) {
            $entry = LedgerEntry::create([
                'shop_id' => $customer->shop_id,
                'credit_customer_id' => $customer->id,
                'type' => LedgerType::Adjustment,
                'amount' => $amount,
                'note' => $note,
                'created_by' => $by?->id,
                'occurred_at' => now(),
            ]);

            $this->recalculate($customer);

            return $entry;
        });
    }

    public function deleteEntry(LedgerEntry $entry): void
    {
        abort_if($entry->type === LedgerType::Charge && $entry->order_id, 422, 'Remove the order from credit instead.');

        $customer = CreditCustomer::withoutGlobalScopes()->findOrFail($entry->credit_customer_id);
        $entry->delete();
        $this->recalculate($customer);
    }

    public function recalculate(CreditCustomer $customer): int
    {
        $balance = (int) LedgerEntry::withoutGlobalScopes()->where('credit_customer_id', $customer->id)->sum('amount');
        $customer->forceFill(['balance' => $balance])->save();

        return $balance;
    }

    public function isOverLimit(CreditCustomer $customer): bool
    {
        return $customer->credit_limit !== null && $customer->balance > $customer->credit_limit;
    }

    /**
     * Entries in date order with the running balance after each one.
     *
     * @return Collection<int, array{entry: LedgerEntry, balance: int}>
     */
    public function statement(CreditCustomer $customer, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        $opening = $from
            ? (int) LedgerEntry::withoutGlobalScopes()->where('credit_customer_id', $customer->id)->where('occurred_at', '<', $from)->sum('amount')
            : 0;

        $running = $opening;

        return LedgerEntry::withoutGlobalScopes()
            ->where('credit_customer_id', $customer->id)
            ->when($from, fn ($q) => $q->where('occurred_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('occurred_at', '<', $to))
            ->with('order:id,token_no,token_date')
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get()
            ->map(function (LedgerEntry $entry) use (&$running) {
                $running += $entry->amount;

                return ['entry' => $entry, 'balance' => $running];
            });
    }

    public function openingBalance(CreditCustomer $customer, CarbonInterface $from): int
    {
        return (int) LedgerEntry::withoutGlobalScopes()->where('credit_customer_id', $customer->id)->where('occurred_at', '<', $from)->sum('amount');
    }

    /**
     * Since when the customer has owed money ("কত দিন ধরে বাকি"): the first entry after the
     * balance was last zero or below. Null when nothing is owed.
     */
    public function owingSince(CreditCustomer $customer): ?CarbonInterface
    {
        if ($customer->balance <= 0) {
            return null;
        }

        $since = null;
        $running = 0;

        foreach (LedgerEntry::withoutGlobalScopes()->where('credit_customer_id', $customer->id)->orderBy('occurred_at')->orderBy('id')->cursor() as $entry) {
            $before = $running;
            $running += $entry->amount;

            if ($running <= 0) {
                $since = null;
            } elseif ($before <= 0) {
                $since = $entry->occurred_at;
            }
        }

        return $since;
    }
}
