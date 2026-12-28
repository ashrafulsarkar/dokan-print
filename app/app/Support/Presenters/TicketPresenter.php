<?php

namespace App\Support\Presenters;

use App\Models\SupportMessage;
use App\Models\SupportTicket;

/** A support ticket as the lists and the ticket pages show it, for the shop or the super admin. */
final class TicketPresenter
{
    /** @return array<string, mixed> */
    public static function row(SupportTicket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'subject' => $ticket->subject,
            'category' => $ticket->category->value,
            'status' => $ticket->status->value,
            'unread' => $ticket->shop_unread,
            'last_message_at' => $ticket->last_message_at->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function messages(SupportTicket $ticket, bool $forAdmin): array
    {
        return $ticket->messages()->with('user:id,name')->orderBy('id')->get()->map(fn (SupportMessage $m) => [
            'id' => $m->id,
            'mine' => $m->from_admin === $forAdmin,
            // The shop sees "support", not the administrator's own name.
            'author' => $m->from_admin && ! $forAdmin ? null : $m->user?->name,
            'body' => $m->body,
            'image_url' => $m->image_path ? route($forAdmin ? 'admin.support.image' : 'support.image', [$ticket, $m]) : null,
            'at' => $m->created_at->toIso8601String(),
        ])->all();
    }
}
