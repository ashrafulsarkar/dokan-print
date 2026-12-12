<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\OrderSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\CvRequest;
use App\Services\Counters;
use App\Services\Cv\CvOrders;
use App\Services\Cv\CvRenderer;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** The shopkeeper types a customer's CV at the counter (Phase 5); it becomes a counter order. */
class CvController extends Controller
{
    public function __construct(private CurrentShop $current) {}

    public function create(Counters $counters): InertiaResponse
    {
        return Inertia::render('dashboard/Cv', [
            'counters' => $counters->active($this->current->get())->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
        ]);
    }

    public function preview(CvRequest $request, CvRenderer $renderer): Response
    {
        $cv = $request->validated('cv');

        return response($renderer->pdf($cv, $request->file('photo')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$renderer->filename($cv).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function store(CvRequest $request, CvOrders $orders): RedirectResponse
    {
        $orders->create($this->current->get(), $request->validated(), $request->file('photo'), OrderSource::Counter);

        return redirect()->route('dashboard')->with('success', __('ui.cv.sent_counter'));
    }
}
