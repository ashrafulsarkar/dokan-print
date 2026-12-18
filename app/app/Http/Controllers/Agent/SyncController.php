<?php

namespace App\Http\Controllers\Agent;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Order;
use App\Services\Orders\OrderStatusActions;
use App\Support\Presenters\BoardContext;
use App\Support\Presenters\OrderPresenter;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Local-first sync (decision 99): the agent keeps the shop's orders in its own database and
 * the dashboard reads them from there. This is the pull side: what changed after the number
 * the agent already has.
 */
class SyncController extends Controller
{
    /** A first sync takes open orders and those of the last days, not the whole history. */
    public const FIRST_SYNC_DAYS = 30;

    public const PAGE = 100;

    public function orders(Request $request, OrderPresenter $presenter): JsonResponse
    {
        $data = $request->validate([
            'after' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::PAGE],
        ]);
        $after = (int) ($data['after'] ?? 0);
        $limit = (int) ($data['limit'] ?? self::PAGE);

        $orders = Order::query()
            ->with(['items.latestPrintJob', 'creditCustomer', 'pendingPayment', 'counter'])
            ->where('sync_seq', '>', $after)
            ->when($after === 0, fn ($q) => $q->where(fn ($q) => $q
                ->whereIn('status', OrderStatus::open())
                ->orWhere('created_at', '>=', now()->subDays(self::FIRST_SYNC_DAYS))))
            ->orderBy('sync_seq')
            ->limit($limit + 1)
            ->get();

        $more = $orders->count() > $limit;
        $orders = $orders->take($limit);

        return response()->json([
            'orders' => $orders->map(fn (Order $o) => [
                ...$presenter->order($o),
                'sync_seq' => $o->sync_seq,
                'updated_at' => $o->updated_at?->toIso8601String(),
            ])->values(),
            // Where to go on from; on an empty page, the shop's current number.
            'cursor' => $orders->isNotEmpty() ? $orders->last()->sync_seq : max($after, (int) $this->device($request)->shop->sync_seq),
            'more' => $more,
        ]);
    }

    /** Everything else the order board shows: presets, services, counters, papers. */
    public function reference(Request $request, BoardContext $context): JsonResponse
    {
        $shop = $this->device($request)->shop;

        return response()->json([
            'shop' => ['id' => $shop->id, 'name' => $shop->name],
            ...$context->for($shop),
        ]);
    }

    /**
     * Push (decision 100): one status change the shop made without internet, as the agent
     * queued it. Sent again after a lost answer, it is answered from the record, never
     * applied twice. A change that no longer fits (the order was handed over or cancelled
     * meanwhile) is skipped and the reason sent back, for the shop to see.
     */
    public function action(Request $request, OrderStatusActions $statuses): JsonResponse
    {
        $data = $request->validate([
            'client_ref' => ['required', 'string', 'size:26', 'alpha_num'],
            'order_id' => ['required', 'integer'],
            'action' => ['required', Rule::in(OrderStatusActions::OFFLINE)],
            'message' => ['required_if:action,problem', 'nullable', 'string', 'max:500'],
            'reason' => ['required_if:action,cancel', 'nullable', 'string', 'max:255'],
            'made_at' => ['required', 'date', 'after:-3 days', 'before:+10 minutes'],
        ]);
        $device = $this->device($request);
        $madeAt = Carbon::parse($data['made_at'])->timezone(config('app.timezone'));

        [$outcome, $reason] = $statuses->applyOffline($device, $data, $madeAt);

        return response()->json(['client_ref' => $data['client_ref'], 'outcome' => $outcome, 'reason' => $reason]);
    }

    private function device(Request $request): Device
    {
        return $request->attributes->get('device');
    }
}
