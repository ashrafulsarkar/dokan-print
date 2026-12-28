<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SupportMessageRequest;
use App\Models\Device;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Services\Files\FileStore;
use App\Services\Support\SupportDesk;
use App\Support\Presenters\TicketPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Support tickets of every shop, the ones waiting for an answer first. */
class SupportController extends Controller
{
    public function __construct(private SupportDesk $desk) {}

    public function index(Request $request): Response
    {
        $status = TicketStatus::tryFrom((string) $request->query('status', TicketStatus::Open->value));

        $tickets = SupportTicket::query()->with('shop:id,name')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('last_message_at')->latest('id')->paginate(50)->withQueryString();

        return Inertia::render('admin/Support', [
            'tickets' => $tickets->getCollection()->map(fn (SupportTicket $t) => TicketPresenter::row($t) + ['shop' => $t->shop?->name]),
            'links' => ['prev' => $tickets->previousPageUrl(), 'next' => $tickets->nextPageUrl()],
            'status' => $status->value ?? 'all',
        ]);
    }

    public function show(SupportTicket $ticket): Response
    {
        $ticket->load(['shop', 'user:id,name,email,phone']);

        return Inertia::render('admin/SupportTicket', [
            'ticket' => TicketPresenter::row($ticket),
            'messages' => TicketPresenter::messages($ticket, forAdmin: true),
            'shop' => ['id' => $ticket->shop->id, 'name' => $ticket->shop->name, 'phone' => $ticket->shop->phone],
            'reporter' => $ticket->user?->only(['name', 'email', 'phone']),
            'page' => $ticket->page,
            'browser' => $ticket->browser,
            'devices' => Device::query()->where('shop_id', $ticket->shop_id)->whereNull('revoked_at')->get()->map(fn (Device $d) => [
                'name' => $d->name,
                'online' => $d->isOnline(),
                'version' => $d->agent_version,
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
            ]),
        ]);
    }

    public function reply(SupportMessageRequest $request, SupportTicket $ticket): RedirectResponse
    {
        $this->desk->replyFromAdmin(
            $ticket,
            $request->user(),
            $request->validated('body'),
            $request->file('image'),
            $request->boolean('close'),
        );

        return back();
    }

    public function close(SupportTicket $ticket): RedirectResponse
    {
        $this->desk->close($ticket);

        return back();
    }

    public function image(SupportTicket $ticket, SupportMessage $message, FileStore $files): StreamedResponse
    {
        abort_unless($message->image_path && $files->exists($message->image_path), 404);

        return $files->disk()->response($message->image_path, null, ['Cache-Control' => 'private, max-age=3600']);
    }
}
