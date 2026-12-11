<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ShopService;
use App\Services\Orders\ManualServiceItems;
use App\Support\CurrentShop;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manual services (§7.3): the owner's list of services (name, description, fixed price or
 * "আলোচনা সাপেক্ষে", needs a file) and adding them to orders as work-list items.
 */
class ServiceController extends Controller
{
    public function __construct(private CurrentShop $current, private ManualServiceItems $items) {}

    public function index(): Response
    {
        $this->authorize('manage', $this->current->get());

        return Inertia::render('shop/Services', [
            'services' => ShopService::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn (ShopService $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'description' => $s->description,
                'price' => $s->price !== null ? $s->price / 100 : null,
                'requires_file' => $s->requires_file,
                'is_active' => $s->is_active,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('manage', $this->current->get());
        $data = $this->validated($request);
        $data['sort_order'] = (int) ShopService::query()->max('sort_order') + 1;
        ShopService::create($data);

        return back();
    }

    public function update(Request $request, ShopService $service): RedirectResponse
    {
        $this->authorizeService($service);
        $service->fill($this->validated($request))->save();

        return back();
    }

    public function destroy(ShopService $service): RedirectResponse
    {
        $this->authorizeService($service);
        // Order items keep their name and price; the link is nulled by the foreign key.
        $service->delete();

        return back();
    }

    /** One click on the order card: add a service to the work list. */
    public function addToOrder(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $data = $request->validate([
            'shop_service_id' => ['required', 'integer', Rule::exists('shop_services', 'id')->where('shop_id', $order->shop_id)],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $service = ShopService::query()->findOrFail($data['shop_service_id']);
        $this->items->add(
            $order,
            $service,
            (int) ($data['quantity'] ?? 1),
            isset($data['price']) ? Money::toPaisa($data['price']) : null,
            $data['note'] ?? null,
        );

        return back();
    }

    public function updateItem(Request $request, OrderItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        abort_unless($item->isManual(), 422);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->items->update($item, (int) $data['quantity'], Money::toPaisa($data['price']), $data['note'] ?? null);

        return back();
    }

    public function done(Request $request, OrderItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        abort_unless($item->isManual(), 422);
        $this->items->setDone($item, $request->boolean('done', true));

        return back();
    }

    public function removeItem(OrderItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        abort_unless($item->isManual(), 422);
        $this->items->remove($item);

        return back();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'requires_file' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['price'] = isset($data['price']) ? Money::toPaisa($data['price']) : null;

        return $data;
    }

    private function authorizeService(ShopService $service): void
    {
        $shop = $this->current->get();
        abort_unless($service->shop_id === $shop->id, 404);
        $this->authorize('manage', $shop);
    }
}
