<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\OrderPayment;
use App\Services\Payments\CustomerPayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The shop checks its bKash app and confirms (or rejects) a customer's TrxID. */
class OrderPaymentController extends Controller
{
    public function __construct(private CustomerPayments $payments) {}

    public function confirm(Request $request, OrderPayment $payment): RedirectResponse
    {
        $this->authorize('update', $payment->order);
        $this->payments->decide($payment, $request->user(), true);

        return back();
    }

    public function reject(Request $request, OrderPayment $payment): RedirectResponse
    {
        $this->authorize('update', $payment->order);
        $this->payments->decide($payment, $request->user(), false);

        return back();
    }
}
