<?php

namespace App\Http\Controllers;

use App\Models\CheckoutOrder;
use App\Services\MidtransHttpService;
use App\Services\PaymentRefused;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/**
 * Our own payment page (no pop-up). Card data goes straight from the browser to Midtrans; this server only
 * ever sees a one-time token. Open for the buyer, or with the signed link that the app gets for its own order.
 */
class PaymentController extends Controller
{
    public function show(Request $request, MidtransHttpService $midtrans, string $orderId)
    {
        $order = $this->findOrder($request, $orderId);
        $order->syncPaymentWithMidtrans();
        $link = fn (string $name) => URL::temporarySignedRoute($name, now()->addHours(2), ['orderId' => $orderId]);

        return view('checkout.pay', [
            'order' => $order,
            'charge' => $order->status === 'pending' ? $order->payment_details['charge'] ?? null : null,
            'rupiah' => $midtrans->grossAmount($order),
            'chargeUrl' => $link('payment.charge'),
            'statusUrl' => $link('payment.status'),
            'inApp' => Auth::id() !== $order->user_id,
        ]);
    }

    public function charge(Request $request, MidtransHttpService $midtrans, string $orderId)
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(MidtransHttpService::METHODS))],
            'card_token' => 'required_if:method,card|nullable|string|max:255',
        ]);
        $this->findOrder($request, $orderId);

        // Two clicks at the same time must not start two payments
        return Cache::lock("payment:{$orderId}", 60)->block(25, function () use ($request, $midtrans, $orderId, $data) {
            $order = $this->findOrder($request, $orderId);
            $order->syncPaymentWithMidtrans(); // maybe the previous method was paid a moment ago

            if ($order->status !== 'pending' || $order->paymentExpiresAt()->lte(now()->addMinute())) {
                return response()->json(['success' => false, 'message' => 'This order can no longer be paid.', 'status' => $order->status], 409);
            }

            $current = $order->payment_details['charge'] ?? null;
            if ($current && $current['method'] === $data['method'] && $data['method'] !== 'card') {
                return response()->json(['success' => true, 'charge' => $current, 'status' => 'pending']);
            }

            try {
                $charge = $midtrans->charge($order, $data['method'], $data['card_token'] ?? null, URL::temporarySignedRoute('payment.show', now()->addHours(2), ['orderId' => $orderId]));
            } catch (PaymentRefused $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            } catch (\Throwable $e) {
                Log::error('Payment could not be started: ' . $e->getMessage(), ['order_id' => $orderId]);

                return response()->json(['success' => false, 'message' => 'The payment could not be started. Please try again in a moment.'], 502);
            }

            return response()->json(['success' => true, 'charge' => $charge, 'status' => $order->fresh()->status]);
        });
    }

    public function status(Request $request, string $orderId)
    {
        $order = $this->findOrder($request, $orderId);
        $order->syncPaymentWithMidtrans();

        return response()->json(['status' => $order->status, 'charge' => $order->payment_details['charge'] ?? null]);
    }

    private function findOrder(Request $request, string $orderId): CheckoutOrder
    {
        $order = CheckoutOrder::where('order_id', $orderId)->firstOrFail();
        abort_unless($order->user_id === Auth::id() || $request->hasValidSignature(), 404);

        return $order;
    }
}
