<?php

namespace App\Support\Presenters;

use App\Enums\ItemType;
use App\Enums\PaymentStatus;
use App\Enums\ProcessingStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Money;

/** Shapes orders for the dashboard board (§8.1). */
class OrderPresenter
{
    public function order(Order $order): array
    {
        return [
            'id' => $order->id,
            'public_id' => $order->public_id,
            'token_no' => $order->token_no,
            'created_at' => $order->created_at->toIso8601String(),
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_note' => $order->customer_note,
            'status' => $order->status->value,
            'column' => $order->status->boardColumn(),
            'problem_message' => $order->problem_message,
            'source' => $order->source->value,
            'subtotal' => $order->subtotal,
            'total' => $order->total,
            'total_display' => Money::format($order->total),
            'total_overridden' => $order->total_overridden,
            'payment_status' => $order->payment_status->value,
            // Part of the money came (the order grew after it was paid).
            'part_paid' => $order->payment_status !== PaymentStatus::Paid && $order->paid_amount > 0 ? [
                'received_display' => Money::format($order->amountReceived()),
                'due_display' => Money::format($order->amountDue()),
            ] : null,
            'credit_customer' => $order->credit_customer_id && $order->creditCustomer ? [
                'id' => $order->creditCustomer->id,
                'name' => $order->creditCustomer->name,
                'phone' => $order->creditCustomer->phone,
                'balance_display' => Money::format($order->creditCustomer->balance),
                'over_limit' => $order->creditCustomer->credit_limit !== null && $order->creditCustomer->balance > $order->creditCustomer->credit_limit,
            ] : null,
            'keep_photos' => $order->keep_photos,
            'counter' => $order->counter_id && $order->counter ? ['id' => $order->counter->id, 'name' => $order->counter->name] : null,
            'payment_method' => $order->payment_method,
            'pending_payment' => ($p = $order->pendingPayment) ? [
                'id' => $p->id,
                'trx_id' => $p->trx_id,
                'sender_number' => $p->sender_number,
                'amount_display' => Money::format($p->amount),
            ] : null,
            'delivered_at' => $order->delivered_at?->toIso8601String(),
            'items' => $order->items->map(fn (OrderItem $i) => $this->item($i))->values(),
        ];
    }

    public function item(OrderItem $item): array
    {
        $job = $item->latestPrintJob;
        $file = fn (string $kind, ?string $path) => $path ? route('dashboard.items.file', [$item, $kind]).'?v='.substr(md5($path), 0, 8) : null;

        $defaults = [];
        if ($item->type === ItemType::PhotoSheet) {
            foreach (['size', 'copies'] as $k) {
                if (! $item->customerChose($k)) {
                    $defaults[] = $k;
                }
            }
        } elseif ($item->type === ItemType::Document) {
            foreach (['copies', 'color'] as $k) {
                if (! $item->customerChose($k)) {
                    $defaults[] = $k;
                }
            }
        }

        return [
            'id' => $item->id,
            'type' => $item->type->value,
            'original_name' => $item->original_name,
            'mime' => $item->mime,
            'is_word' => $item->isWord(),
            'processing_status' => $item->processing_status->value,
            'processing_error' => $item->processing_error,
            'page_count' => $item->page_count,
            'page_count_unverified' => $item->page_count_unverified,
            'page_range' => $item->page_range,
            'copies' => $item->copies,
            'color' => $item->color,
            'paper' => $item->paper,
            'duplex' => $item->duplex,
            'orientation' => $item->orientation,
            'defaults' => $defaults,
            'preset_id' => $item->photo_preset_id,
            'warnings' => $item->warnings ?? [],
            'photo_params' => $item->photo_params,
            'paper_layout' => $item->paper_layout,
            'unit_price' => $item->unit_price,
            'line_total' => $item->line_total,
            'line_total_display' => Money::format($item->line_total),
            'can_print' => $item->processing_status === ProcessingStatus::Ready && $item->print_path !== null && ! $item->isCombinedMember(),
            'note' => $item->note,
            'done' => $item->done_at !== null,
            'service_id' => $item->shop_service_id,
            'combined_into_id' => $item->combined_into_id,
            'is_derived' => (bool) ($item->photo_params['derived'] ?? false),
            'is_shared_sheet' => $item->isCombinedSheet(),
            'from_saved' => $item->saved_photo_id !== null,
            'card_kind' => $item->photo_params['card']['kind'] ?? null,
            'print' => $job ? [
                'type' => $job->type->value,
                'status' => $job->status->value,
                'attempts' => $job->attempts,
                'error' => $job->error,
            ] : null,
            'urls' => [
                'thumb' => $file('thumb', $item->thumbnail_path),
                'original' => $file('original', $item->original_path),
                'straightened' => $file('straightened', $item->straightened_path),
                'mask' => $file('mask', $item->edited_mask_path ?? $item->mask_path),
                'final' => $file('final', $item->final_image_path),
                'print' => $file('print', $item->print_path),
                'digital' => $file('digital', $item->digital_path),
            ],
        ];
    }
}
