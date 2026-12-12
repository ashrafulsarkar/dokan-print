<?php

namespace App\Notifications;

use App\Models\Shop;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** 80% / 100% of the monthly order allowance (§10.3). */
class UsageLimitWarning extends Notification
{
    use Queueable;

    public function __construct(private Shop $shop, private int $level, private int $limit) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = $this->level >= 100 ? 'full' : 'near';

        return (new MailMessage)
            ->subject(__("billing.mail.usage_{$key}.subject", ['shop' => $this->shop->name]))
            ->line(__("billing.mail.usage_{$key}.line", ['limit' => $this->limit]))
            ->action(__('billing.mail.upgrade'), route('billing'));
    }
}
