<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Orders\DerivedItems;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** NID copy (§7.1), file tools (§7.2) and shared photo sheets (§6.4) on the order card. */
class DerivedItemController extends Controller
{
    public function __construct(private DerivedItems $derived) {}

    /** The card sides were found and straightened in the shop's browser (OpenCV.js). */
    public function cardCopy(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $data = $request->validate([
            'front' => ['required', 'file', 'max:4096'],
            // A birth certificate has one page: a second photo must not vanish silently.
            'back' => ['nullable', 'prohibited_if:kind,birth', 'file', 'max:4096'],
            'items' => ['required', 'array', 'min:1', $request->input('kind') === 'birth' ? 'max:1' : 'max:2'],
            'items.*' => ['integer'],
            'kind' => ['nullable', 'in:nid,birth,student,license'],
        ]);

        $this->derived->cardCopy($order, $request->file('front'), $request->file('back'), $data['items'], $data['kind'] ?? 'nid');

        return back();
    }

    public function toolResult(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:102400'],
            'name' => ['required', 'string', 'max:200'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*' => ['integer'],
            'page_count' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'keep_sources' => ['nullable', 'boolean'],
        ]);

        $this->derived->toolResult(
            $order,
            $request->file('file'),
            $data['name'],
            $data['items'],
            $data['page_count'] ?? null,
            $request->boolean('keep_sources'),
        );

        return back();
    }

    public function combinePhotos(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $data = $request->validate(['items' => ['required', 'array', 'min:2', 'max:20'], 'items.*' => ['integer']]);
        $this->derived->combinePhotos($order, $data['items']);

        return back();
    }

    /** Undo: a NID copy, tool result or shared sheet goes; the original items come back. */
    public function destroy(OrderItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        abort_unless($this->derived->isDerived($item), 422);
        $this->derived->remove($item);

        return back();
    }
}
