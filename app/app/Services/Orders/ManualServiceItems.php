<?php

namespace App\Services\Orders;

use App\Enums\ItemType;
use App\Enums\ProcessingStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ShopService;
use App\Services\Credit\CreditLedger;
use App\Services\Printing\PrintPricing;
use App\Services\Printing\PrintService;
use App\Services\SignalService;

/**
 * ম্যানুয়াল সার্ভিস (§7.3): lamination, binding, typing, online forms. Added by the shop in
 * one click; they go on the order's work list instead of the print line. "আলোচনা সাপেক্ষে"
 * services have no list price, so the shop types the price when adding.
 */
class ManualServiceItems
{
    public function __construct(
        private PrintPricing $pricing,
        private PrintService $printing,
        private SignalService $signals,
        private CreditLedger $ledger,
    ) {}

    public function add(Order $order, ShopService $service, int $quantity, ?int $price, ?string $note): OrderItem
    {
        $item = OrderItem::create([
            'shop_id' => $order->shop_id,
            'order_id' => $order->id,
            'type' => ItemType::ManualService,
            'original_name' => $service->name,
            'shop_service_id' => $service->id,
            'copies' => max(1, $quantity),
            'unit_price' => $price ?? (int) $service->price,
            'note' => $note,
            'processing_status' => ProcessingStatus::Ready,
        ]);

        $this->changed($order);

        return $item;
    }

    public function update(OrderItem $item, int $quantity, int $price, ?string $note): void
    {
        $item->forceFill(['copies' => max(1, $quantity), 'unit_price' => $price, 'note' => $note])->save();
        $this->changed($item->order);
    }

    public function setDone(OrderItem $item, bool $done): void
    {
        $item->forceFill(['done_at' => $done ? now() : null])->save();
        $this->changed($item->order);
    }

    public function remove(OrderItem $item): void
    {
        $order = $item->order;
        $item->delete();
        $this->changed($order);
    }

    private function changed(Order $order): void
    {
        $order->unsetRelation('items');
        $this->pricing->priceOrder($order);
        $this->printing->refreshOrderStatus($order);
        $this->ledger->syncOrder($order);
        $this->signals->bumpOrder($order);
    }
}
