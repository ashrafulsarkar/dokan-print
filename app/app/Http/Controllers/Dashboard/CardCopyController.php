<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\OrderSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\CardRequest;
use App\Services\Cards\CardOrders;
use App\Services\Counters;
use App\Services\Printing\PrintService;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Card copy at the counter: the shopkeeper photographs or scans a walk-in customer's card,
 * and it becomes a counter order, sent to the printer at once if asked.
 */
class CardCopyController extends Controller
{
    public function __construct(private CurrentShop $current) {}

    public function create(Counters $counters): Response
    {
        return Inertia::render('dashboard/CardCopy', [
            'counters' => $counters->active($this->current->get())->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
        ]);
    }

    public function store(CardRequest $request, CardOrders $orders, PrintService $printing): RedirectResponse
    {
        $order = $orders->create($this->current->get(), $request->safe()->except(['print_now']), $request->file('front'), $request->file('back'), OrderSource::Counter);

        if ($request->boolean('print_now')) {
            foreach ($order->items as $item) {
                if ($item->print_path && ! $item->printJobs()->exists()) {
                    $printing->queue($item, $request->user());
                }
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('orders.card_sent', ['token' => $order->token_no])]);

        return redirect()->route('dashboard.card-copy');
    }
}
