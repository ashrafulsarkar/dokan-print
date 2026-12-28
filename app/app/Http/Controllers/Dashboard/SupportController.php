<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\TicketCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\SupportMessageRequest;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Services\Files\FileStore;
use App\Services\Support\SupportDesk;
use App\Support\CurrentShop;
use App\Support\Presenters\TicketPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Support tickets of the current shop; owner and staff both report and read. */
class SupportController extends Controller
{
    public function __construct(private CurrentShop $current, private SupportDesk $desk) {}

    public function index(): Response
    {
        return Inertia::render('dashboard/Support', [
            'tickets' => SupportTicket::query()->latest('last_message_at')->latest('id')->limit(100)->get()
                ->map(TicketPresenter::row(...)),
        ]);
    }

    public function store(SupportMessageRequest $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::enum(TicketCategory::class)],
            'page' => ['nullable', 'string', 'max:500'],
        ]);
        $ticket = $this->desk->open($this->current->get(), $request->user(), [
            ...$data,
            'body' => $request->validated('body'),
            'browser' => $request->userAgent(),
        ], $request->file('image'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('support.sent')]);

        return redirect()->route('support.show', $ticket);
    }

    public function show(Request $request, SupportTicket $ticket): Response
    {
        // Not when the super admin looks in as the shop: the shop itself has not read it yet.
        if ($ticket->shop_unread && ! $request->session()->has('impersonator_id')) {
            $ticket->update(['shop_unread' => false]);
        }

        return Inertia::render('dashboard/SupportTicket', [
            'ticket' => TicketPresenter::row($ticket),
            'messages' => TicketPresenter::messages($ticket, forAdmin: false),
        ]);
    }

    public function reply(SupportMessageRequest $request, SupportTicket $ticket): RedirectResponse
    {
        $this->desk->replyFromShop($ticket, $request->user(), $request->validated('body'), $request->file('image'));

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
