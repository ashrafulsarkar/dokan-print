<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Order;
use App\Services\SignalService;
use App\Support\CurrentShop;
use App\Support\Presenters\BoardContext;
use App\Support\Presenters\OrderPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The main order screen (§8.1). Live updates via the shop's signal file. */
class OrderBoardController extends Controller
{
    public function index(Request $request, CurrentShop $current, SignalService $signals, OrderPresenter $presenter): Response
    {
        $shop = $current->get();

        // Read before the orders: the page is at least this fresh, so the browser can tell
        // whether the print agent's local copy (decision 99) is newer than it.
        $seq = (int) $shop->newQuery()->whereKey($shop->id)->value('sync_seq');

        $orders = Order::query()
            ->whereIn('status', OrderStatus::open())
            ->with(['items.latestPrintJob', 'creditCustomer', 'pendingPayment', 'counter'])
            ->orderBy('id')
            ->limit(200)
            ->get();

        $devices = Device::query()->whereNotNull('token_hash')->whereNull('revoked_at')->get();

        return Inertia::render('dashboard/Orders', [
            'orders' => $orders->map(fn (Order $o) => $presenter->order($o))->values(),
            'signal' => ['url' => $signals->url($shop), 'version' => $signals->current($shop), 'push' => $signals->pushUrl($shop)],
            'sync' => ['seq' => $seq],
            'agent' => [
                'paired' => $devices->isNotEmpty(),
                'online' => $devices->contains(fn (Device $d) => $d->isOnline()),
            ],
            ...app(BoardContext::class)->for($shop),
        ]);
    }

    /** Recently finished orders (delivered / cancelled), for reprints. */
    public function history(Request $request, OrderPresenter $presenter): Response
    {
        $search = trim((string) $request->query('q'));

        $orders = Order::query()
            ->with(['items.latestPrintJob', 'creditCustomer', 'pendingPayment', 'counter'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('customer_phone', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")
                ->orWhere('token_no', ctype_digit($search) ? (int) $search : -1)))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render('dashboard/History', [
            'orders' => $orders->through(fn (Order $o) => $presenter->order($o)),
            'q' => $search,
        ]);
    }
}
