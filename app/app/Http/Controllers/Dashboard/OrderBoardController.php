<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Order;
use App\Models\PhotoPreset;
use App\Models\ShopService;
use App\Services\Counters;
use App\Services\SignalService;
use App\Support\CurrentShop;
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

        $orders = Order::query()
            ->whereIn('status', OrderStatus::open())
            ->with(['items.latestPrintJob', 'creditCustomer', 'pendingPayment', 'counter'])
            ->orderBy('id')
            ->limit(200)
            ->get();

        $devices = Device::query()->whereNotNull('token_hash')->whereNull('revoked_at')->get();

        return Inertia::render('dashboard/Orders', [
            'orders' => $orders->map(fn (Order $o) => $presenter->order($o))->values(),
            'signal' => ['url' => $signals->url($shop), 'version' => $signals->current($shop)],
            'counters' => app(Counters::class)->active($shop)->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'agent' => [
                'paired' => $devices->isNotEmpty(),
                'online' => $devices->contains(fn (Device $d) => $d->isOnline()),
            ],
            'presets' => $shop->photoPresets()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn (PhotoPreset $p) => $p->engineRules())->values(),
            'papers' => ['document' => ['A4', 'Legal', 'Letter'], 'photo' => ['4R', 'A4']],
            'savedPhotoDays' => max(1, min(30, (int) $shop->saved_photo_days)),
            'services' => ShopService::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn (ShopService $s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'price' => $s->price !== null ? $s->price / 100 : null,
                    'requires_file' => $s->requires_file,
                ])->values(),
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
