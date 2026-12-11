<?php

namespace App\Services\Printing;

use App\Enums\ItemType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PriceRule;
use App\Models\Shop;
use App\Support\PageRange;
use Illuminate\Support\Collection;

/**
 * Prices order items from the shop's price_rules, with quantity tiers (§8.3, §12.1).
 *
 * Documents: printed pages × copies × per-page rate. The tier is chosen from the total
 * number of pages printed (e.g. more than 50 B/W pages → ৳1.50 instead of ৳2).
 * Photos: the preset's price override, else the shop's "photo" rule, charged per sheet or
 * per copy depending on the shop setting.
 */
class PrintPricing
{
    /** @var array<int, Collection<int, PriceRule>> */
    private array $rulesCache = [];

    /**
     * @return array{unit_price: int, line_total: int, known: bool}
     */
    public function priceItem(OrderItem $item, ?Shop $shop = null): array
    {
        $shop ??= $item->order->shop;

        // Included in a NID copy, a merged PDF or a shared sheet: charged there instead.
        if ($item->isCombinedMember()) {
            return ['unit_price' => 0, 'line_total' => 0, 'known' => true];
        }

        return match ($item->type) {
            ItemType::Document => $this->document($item, $shop),
            ItemType::PhotoSheet => $this->photo($item, $shop),
            ItemType::NidCopy => $this->simple($shop, 'nid_copy', $item->copies, $item->paper),
            ItemType::ManualService => $this->manual($item),
        };
    }

    /** Recalculate every item and the order totals (unless the shop overrode the total). */
    public function priceOrder(Order $order): Order
    {
        $order->loadMissing('items', 'shop');
        $subtotal = 0;

        foreach ($order->items as $item) {
            $price = $this->priceItem($item, $order->shop);
            $item->forceFill(['unit_price' => $price['unit_price'], 'line_total' => $price['line_total']])->save();
            $subtotal += $price['line_total'];
        }

        $order->subtotal = $subtotal;

        if (! $order->total_overridden) {
            $order->total = max($subtotal, (int) $order->shop->setting('min_order_total'));
        }

        $order->save();

        return $order;
    }

    /** Whether every item in the order has a known price (for "আনুমানিক ৳৪০"). */
    public function isKnown(Order $order): bool
    {
        return $order->items->every(fn (OrderItem $i) => $this->priceItem($i, $order->shop)['known']);
    }

    private function document(OrderItem $item, Shop $shop): array
    {
        $pages = PageRange::count($item->page_range, $item->page_count);

        if (! $pages) {
            return ['unit_price' => 0, 'line_total' => 0, 'known' => false];
        }

        $units = $pages * max(1, $item->copies);
        $service = $item->color ? 'color_page' : 'bw_page';
        $rule = $this->findRule($shop, $service, $item->paper, $item->duplex, $units)
            ?? ($item->duplex ? $this->findRule($shop, $service, $item->paper, false, $units) : null);

        if (! $rule) {
            return ['unit_price' => 0, 'line_total' => 0, 'known' => false];
        }

        return ['unit_price' => $rule->unit_price, 'line_total' => $rule->unit_price * $units, 'known' => true];
    }

    private function photo(OrderItem $item, Shop $shop): array
    {
        $preset = $item->photoPreset;

        if (! $preset) {
            return ['unit_price' => 0, 'line_total' => 0, 'known' => false];
        }

        $override = $shop->photoPresets()->whereKey($preset->id)->first()?->pivot?->price_override;
        $perCopy = $shop->setting('photo_pricing_mode') === 'per_copy';

        if (! $preset->isPrintable()) {
            // Digital-only file (e.g. Teletalk): one price per item.
            $quantity = 1;
        } elseif ($perCopy) {
            $quantity = max(1, $item->copies);
        } else {
            $quantity = max(1, (int) ($item->paper_layout['sheets'] ?? 1));
        }

        if ($override !== null) {
            return ['unit_price' => (int) $override, 'line_total' => (int) $override * $quantity, 'known' => true];
        }

        $rule = $this->findRule($shop, 'photo', $item->paper, false, $quantity)
            ?? $this->findRule($shop, 'passport_sheet', $item->paper, false, $quantity);

        if (! $rule) {
            return ['unit_price' => 0, 'line_total' => 0, 'known' => false];
        }

        return ['unit_price' => $rule->unit_price, 'line_total' => $rule->unit_price * $quantity, 'known' => true];
    }

    private function simple(Shop $shop, string $service, int $quantity, ?string $paper): array
    {
        $quantity = max(1, $quantity);
        $rule = $this->findRule($shop, $service, $paper, false, $quantity);

        if (! $rule) {
            return ['unit_price' => 0, 'line_total' => 0, 'known' => false];
        }

        return ['unit_price' => $rule->unit_price, 'line_total' => $rule->unit_price * $quantity, 'known' => true];
    }

    private function manual(OrderItem $item): array
    {
        $price = $item->unit_price;

        return ['unit_price' => $price, 'line_total' => $price * max(1, $item->copies), 'known' => $price > 0];
    }

    /**
     * The rule for this service with the highest min_qty not above $quantity. A rule with
     * the exact paper wins over one with paper = null (any paper).
     */
    private function findRule(Shop $shop, string $service, ?string $paper, bool $duplex, int $quantity): ?PriceRule
    {
        $rules = $this->rulesCache[$shop->id] ??= PriceRule::withoutGlobalScopes()->where('shop_id', $shop->id)->get();

        $candidates = $rules->filter(fn (PriceRule $r) => $r->service === $service
            && $r->duplex === $duplex
            && $r->min_qty <= $quantity
            && ($r->paper === null || $r->paper === $paper));

        return $candidates
            ->sortBy([
                fn (PriceRule $a, PriceRule $b) => ($b->paper !== null) <=> ($a->paper !== null),
                fn (PriceRule $a, PriceRule $b) => $b->min_qty <=> $a->min_qty,
            ])
            ->first();
    }

    public function flush(): void
    {
        $this->rulesCache = [];
    }
}
