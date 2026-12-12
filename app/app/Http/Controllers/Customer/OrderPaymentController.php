<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\SubmitTrxRequest;
use App\Models\Order;
use App\Services\Payments\CustomerPayments;
use App\Support\CurrentShop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The customer pays the shop with bKash from the status page (optional; cash is the default). */
class OrderPaymentController extends Controller
{
    public function __construct(private CustomerPayments $payments) {}

    public function checkout(string $publicId): Response
    {
        return Inertia::location($this->payments->startCheckout($this->find($publicId)));
    }

    public function callback(Request $request): RedirectResponse
    {
        $result = $this->payments->callback((string) $request->query('paymentID'), (string) $request->query('status'));
        abort_if($result === null, 404);
        [$order, $paid] = $result;

        return redirect()->route('customer.order', ['publicId' => $order->public_id, 'paid' => $paid ? 1 : 0]);
    }

    public function trx(SubmitTrxRequest $request, string $publicId): JsonResponse
    {
        $order = $this->find($publicId);
        $this->payments->submitTrx($order, $request->validated('trx_id'), $request->validated('sender_number'));

        return response()->json($this->payments->options($order->refresh()));
    }

    private function find(string $publicId): Order
    {
        $order = Order::withoutGlobalScopes()->with('shop')->where('public_id', $publicId)->firstOrFail();
        app(CurrentShop::class)->set($order->shop);

        return $order;
    }
}
