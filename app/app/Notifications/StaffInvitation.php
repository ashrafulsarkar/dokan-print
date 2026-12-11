<?php

namespace App\Notifications;

use App\Models\Shop;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent straight away (no queue worker on shared hosting, §3.1). */
class StaffInvitation extends Notification
{
    use Queueable;

    public function __construct(private Shop $shop, private string $url, private string $inviter) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('staff.mail.subject', ['shop' => $this->shop->name]))
            ->greeting(__('staff.mail.greeting'))
            ->line(__('staff.mail.line', ['inviter' => $this->inviter, 'shop' => $this->shop->name]))
            ->action(__('staff.mail.action'), $this->url)
            ->line(__('staff.mail.expiry'));
    }
}
