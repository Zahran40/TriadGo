<?php

namespace App\Http\Controllers;

use App\Models\CheckoutOrder;
use App\Services\CheckoutService;
use App\Services\MidtransHttpService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class CheckoutController extends Controller
{
    /**
     * Create the order + Midtrans payment from the cart. All amounts are calculated on the server.
     */
    public function process(Request $request, CheckoutService $checkout)
    {
        $billing = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:20',
            'address' => 'required|string|max:1000',
            'city' => 'required|string|max:255',
            'state' => 'required|string|max:255',
            'zip_code' => 'required|string|max:10',
            'country' => ['required', 'string', \Illuminate\Validation\Rule::in(\App\Services\SeaRoute::countries())],
            'notes' => 'nullable|string|max:1000',
        ]);

        $order = $checkout->createOrder(Auth::user(), $billing);

        return response()->json([
            'success' => true,
            'message' => 'Order created successfully',
            'order_id' => $order->order_id,
            'pay_url' => $order->paymentUrl(),
            'total_amount' => $order->total_amount,
            'currency' => $order->currency,
        ]);
    }

    /**
     * Handle Midtrans notification/webhook (signature already checked by VerifyMidtransSignature)
     */
    public function handleNotification(Request $request, MidtransHttpService $midtrans)
    {
        try {
            $processed = $midtrans->handleNotification($request->all());
        } catch (Exception $e) {
            Log::error('Midtrans notification error: ' . $e->getMessage());

            // A 5xx makes Midtrans retry later, so a temporary problem doesn't lose a payment
            return response()->json(['status_code' => '500', 'status_message' => 'Temporary error'], 500);
        }

        return response()->json([
            'status_code' => $processed ? '200' : '404',
            'status_message' => $processed ? 'Success, notification processed' : 'Order not found',
        ]);
    }

    public function success(Request $request, $orderId = null)
    {
        $order = $this->findOwnOrder($orderId ?? $request->query('order_id'));
        $order->syncPaymentWithMidtrans();

        // Never show "payment successful" for an order Midtrans hasn't confirmed
        if ($order->status !== 'paid') {
            return view($order->status === 'pending' ? 'checkout.pending' : 'checkout.error', compact('order'));
        }

        return view('checkout.success', compact('order'));
    }

    public function pending(Request $request, $orderId = null)
    {
        $order = $this->findOwnOrder($orderId ?? $request->query('order_id'));

        return view('checkout.pending', compact('order'));
    }

    public function error(Request $request, $orderId = null)
    {
        $order = $this->findOwnOrder($orderId ?? $request->query('order_id'));

        return view('checkout.error', compact('order'));
    }

    public function getOrderStatus($orderId)
    {
        $order = $this->findOwnOrder($orderId);
        $order->syncPaymentWithMidtrans();

        return response()->json([
            'status' => 'success',
            'payment_status' => $order->status,
            'order' => [
                'id' => $order->order_id,
                'status' => $order->status,
                'total_amount' => $order->formatted_total,
                'payment_method' => $order->payment_method,
                'created_at' => $order->created_at->format('Y-m-d H:i:s'),
                'payment_completed_at' => $order->payment_completed_at?->format('Y-m-d H:i:s'),
            ],
        ]);
    }

    private function findOwnOrder(?string $orderId): CheckoutOrder
    {
        return CheckoutOrder::where('order_id', $orderId)->where('user_id', Auth::id())->firstOrFail();
    }
}
