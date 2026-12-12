<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Counter;
use App\Models\Device;
use App\Models\Shop;
use App\Services\PosterService;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Counters inside one shop (Phase 5). Owner only; adding needs the `branches` feature. */
class CounterController extends Controller
{
    public const MAX = 20;

    public function __construct(private CurrentShop $current) {}

    public function index(PosterService $posters): Response
    {
        $shop = $this->shop();
        $devices = Device::query()->whereNull('revoked_at')->get(['id', 'name', 'counter_id']);

        return Inertia::render('shop/Counters', [
            'allowed' => $shop->plan()->allows('branches'),
            'counters' => Counter::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn (Counter $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'is_active' => $c->is_active,
                'url' => $c->uploadUrl(),
                'qr_svg' => $posters->qrSvgFor($c->uploadUrl(), 160),
                'devices' => $devices->where('counter_id', $c->id)->pluck('name')->values(),
            ]),
            'shared_devices' => $devices->whereNull('counter_id')->pluck('name')->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->shop();
        $data = $request->validate(['name' => ['required', 'string', 'max:40']]);
        abort_if(Counter::query()->count() >= self::MAX, 422);

        Counter::query()->create($data + ['sort_order' => (int) Counter::query()->max('sort_order') + 1]);

        return back();
    }

    public function update(Request $request, Counter $counter): RedirectResponse
    {
        $this->shop();
        $counter->update($request->validate([
            'name' => ['required', 'string', 'max:40'],
            'is_active' => ['boolean'],
        ]));

        return back();
    }

    /** Orders and computers of a removed counter become "any counter" (FK set null). */
    public function destroy(Counter $counter): RedirectResponse
    {
        $this->shop();
        $counter->delete();

        return back();
    }

    private function shop(): Shop
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);

        return $shop;
    }
}
