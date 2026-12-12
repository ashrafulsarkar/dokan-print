<?php

namespace App\Services\Channels;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Channels\Telegram\TelegramClient;
use App\Services\Channels\WhatsApp\WhatsAppClient;
use Illuminate\Support\Facades\Log;

/**
 * Sends order news to the customer on the channel the order came from (§16): the Telegram
 * chat or the WhatsApp number. Texts are in lang/{bn,en}/channels.php.
 */
class CustomerNotifier
{
    public function __construct(private TelegramClient $telegram, private WhatsAppClient $whatsapp) {}

    public function notify(Order $order): void
    {
        $text = $this->text($order);

        if ($text === null) {
            return;
        }

        match ($order->notify_channel) {
            'telegram' => $this->telegram->sendMessage((int) $order->notify_to, $text),
            'whatsapp' => $this->whatsapp->notifyOrder($order, $text),
            default => Log::info('notify: unknown channel', ['order' => $order->id, 'channel' => $order->notify_channel]),
        };
    }

    public function text(Order $order, ?string $locale = null): ?string
    {
        $vars = [
            'token' => $order->token_no,
            'shop' => $order->shop->name,
            'url' => route('customer.order', $order->public_id),
            'message' => $order->problem_message ?? '',
            'reason' => $order->cancel_reason ?? '',
        ];
        $locale ??= $order->shop->locale ?? 'bn';

        return match ($order->status) {
            OrderStatus::Ready => __('channels.notify.ready', $vars, $locale),
            OrderStatus::NeedsCustomer => __('channels.notify.needs_customer', $vars, $locale),
            OrderStatus::Cancelled => __('channels.notify.cancelled', $vars, $locale),
            default => null,
        };
    }
}
