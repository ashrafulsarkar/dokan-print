<?php

namespace App\Notifications;

use App\Models\Shop;
use App\Models\Subscription;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Renewal reminders 7 days and 1 day before the end, and when grace starts (§10.4). */
class RenewalReminder extends Notification
{
    use Queueable;

    public function __construct(private Shop $shop, private Subscription $subscription, private string $kind) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $trial = $this->subscription->isTrial() ? 'trial' : 'paid';
        $end = $this->subscription->endsAt()?->timezone(config('app.timezone'))->format('d/m/Y');

        return (new MailMessage)
            ->subject(__("billing.mail.reminder.{$this->kind}.subject", ['shop' => $this->shop->name]))
            ->line(__("billing.mail.reminder.{$this->kind}.{$trial}", [
                'date' => $end,
                'plan' => $this->subscription->plan?->name[app()->getLocale()] ?? $this->subscription->plan?->slug,
                'price' => Money::format($this->subscription->price_paid),
            ]))
            ->action(__('billing.mail.renew'), route('billing'));
    }
}
