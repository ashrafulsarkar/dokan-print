<?php

namespace App\Services\Channels\Sms;

use App\Models\Order;
use App\Models\Shop;
use App\Models\SmsMessage;

/**
 * Order SMS paid by the platform (Phase 5). Each plan has `sms_per_month`; a plan
 * without the key gets none, so a new plan never spends money by accident. The shop can
 * switch SMS off (setting `sms_notify`).
 */
class SmsService
{
    public function __construct(private SmsGateway $gateway) {}

    public function limit(Shop $shop): int
    {
        return $shop->plan()->limit('sms_per_month') ?? 0;
    }

    public function usedThisMonth(Shop $shop): int
    {
        return SmsMessage::withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->where('status', 'sent')
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();
    }

    /** Offer "SMS when ready" to the customer? */
    public function available(Shop $shop): bool
    {
        if (! $this->gateway->configured() || ! $shop->setting('sms_notify')) {
            return false;
        }

        $limit = $this->limit($shop);

        return $limit < 0 || ($limit > 0 && $this->usedThisMonth($shop) < $limit);
    }

    public function sendForOrder(Order $order, string $text): void
    {
        $shop = $order->shop;
        $to = '88'.$order->notify_to;
        $record = fn (string $status, ?string $error = null) => SmsMessage::withoutGlobalScopes()->create([
            'shop_id' => $shop->id, 'order_id' => $order->id, 'to' => $to,
            'body' => mb_substr($text, 0, 500), 'status' => $status, 'error' => $error,
        ]);

        // Allowance used up (or SMS switched off) after the order was placed: skip, keep a note.
        if (! $this->available($shop)) {
            $record('skipped', 'limit or off');

            return;
        }

        $error = $this->gateway->send($to, $text);
        $record($error === null ? 'sent' : 'failed', $error);
    }
}
