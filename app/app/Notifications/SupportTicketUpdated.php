<?php

namespace App\Notifications;

use App\Models\SupportMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** A new message in a support ticket: to the super admin when a shop writes, to the shop when it is answered. */
class SupportTicketUpdated extends Notification
{
    use Queueable;

    public function __construct(public SupportMessage $message) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $ticket = $this->message->ticket;
        $side = $this->message->from_admin ? 'shop' : 'admin';
        $words = ['id' => $ticket->id, 'shop' => $ticket->shop->name, 'subject' => $ticket->subject, 'name' => $this->message->user?->name];

        return (new MailMessage)
            ->subject(__("support.mail.{$side}.subject", $words))
            ->greeting(__('support.mail.greeting', ['name' => $notifiable->name]))
            ->line(__("support.mail.{$side}.line", $words))
            ->line($this->quote())
            ->lineIf((bool) $this->message->image_path, __('support.mail.image'))
            ->action(__('support.mail.action'), $side === 'admin' ? route('admin.support.show', $ticket) : route('support.show', $ticket))
            ->line(__('support.mail.no_reply'));
    }

    /** The message as it was typed. One HTML block, so nothing in it is read as Markdown. */
    private function quote(): HtmlString
    {
        $text = str_replace(["\r\n", "\r", "\n"], '<br>', e(Str::limit($this->message->body, 1500)));

        return new HtmlString('<div style="border-left:3px solid #0f766e;padding:4px 12px;margin:0 0 16px">'.$text.'</div>');
    }
}
