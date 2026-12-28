<?php

namespace App\Services\Support;

use App\Enums\TicketStatus;
use App\Models\Shop;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\SupportTicketUpdated;
use App\Services\Files\FileStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/** Support tickets between a shop and the super admin, with an email to the other side. */
class SupportDesk
{
    /** Screenshots are deleted this long after the ticket is closed. */
    public const IMAGE_DAYS = 30;

    public function __construct(private FileStore $files) {}

    /** @param  array{category: string, body: string, page?: ?string, browser?: ?string}  $data */
    public function open(Shop $shop, User $by, array $data, ?UploadedFile $image = null): SupportTicket
    {
        $message = DB::transaction(function () use ($shop, $by, $data, $image) {
            $ticket = SupportTicket::query()->create([
                'shop_id' => $shop->id,
                'user_id' => $by->id,
                'category' => $data['category'],
                // The shop writes one text; its first line is the title.
                'subject' => Str::limit(Str::squish(strtok($data['body'], "\r\n") ?: $data['body']), 80),
                'status' => TicketStatus::Open,
                'page' => isset($data['page']) ? Str::limit($data['page'], 190, '') : null,
                'browser' => isset($data['browser']) ? Str::limit($data['browser'], 250, '') : null,
                'last_message_at' => now(),
            ]);

            return $this->add($ticket, $by, $data['body'], $image, fromAdmin: false);
        });

        $this->mailAdmins($message);

        return $message->ticket;
    }

    /** The shop writes again; that also reopens a closed ticket. */
    public function replyFromShop(SupportTicket $ticket, User $by, string $body, ?UploadedFile $image = null): void
    {
        $message = DB::transaction(function () use ($ticket, $by, $body, $image) {
            $ticket->update(['status' => TicketStatus::Open, 'closed_at' => null, 'last_message_at' => now()]);

            return $this->add($ticket, $by, $body, $image, fromAdmin: false);
        });

        $this->mailAdmins($message);
    }

    public function replyFromAdmin(SupportTicket $ticket, User $by, string $body, ?UploadedFile $image = null, bool $close = false): void
    {
        $message = DB::transaction(function () use ($ticket, $by, $body, $image, $close) {
            $ticket->update([
                'status' => $close ? TicketStatus::Closed : TicketStatus::Answered,
                'closed_at' => $close ? now() : null,
                'shop_unread' => true,
                'last_message_at' => now(),
            ]);

            return $this->add($ticket, $by, $body, $image, fromAdmin: true);
        });

        // Who asked, and the owner when that was someone else.
        $this->mail(collect([$ticket->user, $ticket->shop->owner]), $message);
    }

    public function close(SupportTicket $ticket): void
    {
        $ticket->update(['status' => TicketStatus::Closed, 'closed_at' => now()]);
    }

    /** What the menu and the support button count: tickets waiting for this person's side. */
    public function waiting(User $user, ?Shop $shop): int
    {
        return match (true) {
            (bool) $user->is_super_admin => SupportTicket::withoutGlobalScopes()->where('status', TicketStatus::Open)->count(),
            $shop !== null => SupportTicket::withoutGlobalScopes()->where('shop_id', $shop->id)->where('shop_unread', true)->count(),
            default => 0,
        };
    }

    /** Delete screenshots of tickets that were closed a while ago; the text stays. */
    public function pruneImages(): int
    {
        $old = SupportMessage::query()->whereNotNull('image_path')
            ->whereHas('ticket', fn ($q) => $q->withoutGlobalScopes()
                ->where('status', TicketStatus::Closed)->where('closed_at', '<', now()->subDays(self::IMAGE_DAYS)))
            ->get();

        foreach ($old as $message) {
            $this->files->delete($message->image_path);
            $message->update(['image_path' => null]);
        }

        return $old->count();
    }

    private function add(SupportTicket $ticket, User $by, string $body, ?UploadedFile $image, bool $fromAdmin): SupportMessage
    {
        $message = $ticket->messages()->create([
            'user_id' => $by->id,
            'from_admin' => $fromAdmin,
            'body' => $body,
            'image_path' => $image?->store("shops/{$ticket->shop_id}/support", 'local') ?: null,
        ]);

        return $message->setRelation('ticket', $ticket);
    }

    private function mailAdmins(SupportMessage $message): void
    {
        $this->mail(User::query()->where('is_super_admin', true)->get(), $message);
    }

    /**
     * After the page is sent, so a slow or broken mail server never holds up a ticket.
     *
     * @param  Collection<int, User|null>  $to
     */
    private function mail(Collection $to, SupportMessage $message): void
    {
        $to = $to->filter()->unique('id');

        defer(function () use ($to, $message) {
            foreach ($to as $user) {
                rescue(fn () => $user->notify((new SupportTicketUpdated($message))->locale($user->locale ?: config('app.locale'))));
            }
        });
    }
}
