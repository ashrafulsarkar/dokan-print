<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionPaymentStatus;
use App\Services\Billing\CheckoutService;
use App\Services\Billing\Gateways\PaymentGateways;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;

/**
 * Where SSLCommerz sends the browser back (success/fail/cancel) and its server-to-server
 * IPN. No login or CSRF here: the gateway posts cross-site, so the session cookie may not
 * come along. Nothing is trusted from the post — the payment is checked with the gateway.
 */
class PaymentCallbackController extends Controller
{
    public function __construct(private PaymentGateways $gateways, private CheckoutService $checkout) {}

    public function sslReturn(Request $request, string $result): RedirectResponse
    {
        $gateway = $this->gateways->get('sslcommerz');
        $payment = $gateway?->findPayment($request->all());

        if ($payment && $result === 'success' && ($answer = $gateway->verify($payment, $request->all()))) {
            $this->checkout->complete($payment, $answer);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('billing.paid_now')]);
        } else {
            if ($payment && $payment->status === SubscriptionPaymentStatus::Pending && $result !== 'success') {
                $payment->forceFill(['status' => SubscriptionPaymentStatus::Failed, 'rejected_reason' => $result])->save();
            }
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('billing.online_not_paid')]);
        }

        return redirect()->route('billing');
    }

    public function sslIpn(Request $request): Response
    {
        $gateway = $this->gateways->get('sslcommerz');
        $payment = $gateway?->findPayment($request->all());

        if ($payment && ($answer = $gateway->verify($payment, $request->all()))) {
            $this->checkout->complete($payment, $answer);

            return response('ok');
        }

        return response('ignored', 202);
    }
}
