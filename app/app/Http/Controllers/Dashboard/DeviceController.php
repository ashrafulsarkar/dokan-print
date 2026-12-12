<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Counter;
use App\Models\Device;
use App\Models\Setting;
use App\Services\Counters;
use App\Services\Devices\DeviceService;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Print agent devices (§8.6). */
class DeviceController extends Controller
{
    public function __construct(private DeviceService $devices, private CurrentShop $current) {}

    public function index(): Response
    {
        $this->authorize('manage', $this->current->get());

        return Inertia::render('shop/Devices', [
            'devices' => Device::query()->whereNull('revoked_at')->latest('id')->get()->map(fn (Device $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'paired' => $d->isPaired(),
                'online' => $d->isOnline(),
                'paused' => $d->paused,
                'pairing_expires_at' => $d->pairing_expires_at?->toIso8601String(),
                'agent_version' => $d->agent_version,
                'os' => $d->os,
                'printers' => $d->printers ?? [],
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                'document_printer' => $d->document_printer,
                'photo_printer' => $d->photo_printer,
                'color_printer' => $d->color_printer,
                'accepts' => $d->accepts ?? ['document', 'photo'],
                'counter_id' => $d->counter_id,
            ]),
            'counters' => app(Counters::class)->active($this->current->get())->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'pairing' => session('pairing'),
            'agent' => [
                'version' => Setting::get('latest_agent_version'),
                'download_url' => config('dokanprint.agent_download_url'),
                'server_url' => url('/'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('manage', $this->current->get());
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);

        $result = $this->devices->createPairing($this->current->get(), $data['name']);

        // The code is shown once (flashed), never stored in clear text.
        return back()->with('pairing', ['device_id' => $result['device']->id, 'code' => $result['code']]);
    }

    public function code(Device $device): RedirectResponse
    {
        $this->authorize('update', $device);
        abort_if($device->isPaired(), 422);

        return back()->with('pairing', ['device_id' => $device->id, 'code' => $this->devices->refreshPairing($device)]);
    }

    public function update(Request $request, Device $device): RedirectResponse
    {
        $this->authorize('update', $device);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'document_printer' => ['nullable', 'string', 'max:200'],
            'photo_printer' => ['nullable', 'string', 'max:200'],
            'color_printer' => ['nullable', 'string', 'max:200'],
            'accepts' => ['required', 'array', 'min:1'],
            'accepts.*' => ['in:document,photo'],
            'counter_id' => ['nullable', 'integer', Rule::in(Counter::query()->pluck('id')->all())],
        ]);

        $device->fill($data)->save();

        return back();
    }

    public function destroy(Device $device): RedirectResponse
    {
        $this->authorize('delete', $device);
        $this->devices->revoke($device);

        return back();
    }
}
