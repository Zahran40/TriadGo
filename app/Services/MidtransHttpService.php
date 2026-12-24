<?php

namespace App\Services;

use App\Models\CheckoutOrder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MidtransHttpService
{
    protected $serverKey;
    protected $isProduction;

    public function __construct()
    {
        $this->serverKey = config('midtrans.server_key');
        $this->isProduction = (bool) config('midtrans.is_production');
    }

    /**
     * Payment methods of our own payment page. "snap" is the hosted page of Midtrans with every other method.
     */
    public const METHODS = [
        'card' => 'Credit or debit card',
        'qris' => 'QRIS',
        'gopay' => 'GoPay',
        'shopeepay' => 'ShopeePay',
        'bca' => 'BCA',
        'mandiri' => 'Mandiri',
        'bni' => 'BNI',
        'bri' => 'BRI',
        'permata' => 'Permata',
        'indomaret' => 'Indomaret',
        'alfamart' => 'Alfamart',
        'snap' => 'Other methods',
    ];

    /**
     * Start a payment with the chosen method and store what the customer needs to finish it
     * (account number, QR code, payment code or page) in payment_details.charge.
     *
     * Midtrans accepts an order ID only once, so every attempt gets its own: "<order id>-P<number>".
     */
    public function charge(CheckoutOrder $order, string $method, ?string $cardToken, string $returnUrl): array
    {
        $previous = $order->payment_details['charge'] ?? null;
        $previousId = $order->payment_gateway_order_id;
        $attempt = (int) ($order->payment_details['attempt'] ?? 0) + 1;
        $attemptId = "{$order->order_id}-P{$attempt}";
        $minutes = (int) floor(now()->diffInMinutes($order->paymentExpiresAt()));

        // Saved before calling Midtrans: a late "cancel" message of the old attempt no longer belongs to this order
        $order->update([
            'payment_gateway_order_id' => $attemptId,
            'payment_details' => array_merge($order->payment_details ?? [], ['attempt' => $attempt, 'charge' => null]),
        ]);

        if ($previous && $previousId) {
            $this->cancel($previousId);
        }

        $items = $this->buildItemDetails($order);
        $common = [
            'transaction_details' => ['order_id' => $attemptId, 'gross_amount' => $this->grossAmount($order)],
            'item_details' => $items,
            'customer_details' => $this->customerDetails($order),
        ];

        if ($method === 'snap') {
            $response = $this->request()->post($this->isProduction
                ? 'https://app.midtrans.com/snap/v1/transactions'
                : 'https://app.sandbox.midtrans.com/snap/v1/transactions', $common + [
                    'credit_card' => ['secure' => true],
                    'expiry' => ['unit' => 'minute', 'duration' => $minutes],
                    'callbacks' => ['finish' => $returnUrl],
                ])->throw()->json();
            $charge = ['kind' => 'redirect', 'url' => $response['redirect_url']];
        } else {
            $response = $this->request()->post($this->apiUrl('charge'), $common + [
                'custom_expiry' => ['order_time' => now()->format('Y-m-d H:i:s O'), 'expiry_duration' => $minutes, 'unit' => 'minute'],
            ] + $this->methodDetails($method, $cardToken, $returnUrl))->json();
            $code = (string) ($response['status_code'] ?? '');

            if (!in_array($code, ['200', '201'], true)) {
                Log::warning('Midtrans refused a charge', [
                    'order_id' => $attemptId, 'method' => $method, 'status_code' => $code, 'message' => $response['status_message'] ?? null,
                ]);
                throw new PaymentRefused($method === 'card' && $code === '202'
                    ? 'Your bank declined this card. Try another card or another payment method.'
                    : self::METHODS[$method] . ' is not available right now. Please choose another payment method.');
            }

            $charge = $this->instructions($method, $response);
            if (($response['transaction_status'] ?? null) !== 'pending') {
                $order->applyMidtransStatus($response); // a card without 3-D Secure can be paid at once
            }
        }

        $charge += ['method' => $method, 'label' => self::METHODS[$method]];
        $order->update(['payment_details' => array_merge($order->payment_details ?? [], ['charge' => $charge])]);

        return $charge;
    }

    /** Exactly the sum of the items in rupiah; Midtrans refuses any other amount */
    public function grossAmount(CheckoutOrder $order): int
    {
        return array_sum(array_map(fn ($item) => $item['price'] * $item['quantity'], $this->buildItemDetails($order)));
    }

    /** Stop an attempt that has not been paid. Fails harmlessly when nothing was started. */
    public function cancel(string $attemptId): void
    {
        try {
            // "expire" works for every waiting payment; a card in progress can only be cancelled
            $result = $this->request()->post($this->apiUrl("{$attemptId}/expire"))->json('status_code');
            if (!in_array((string) $result, ['407', '404'], true)) {
                $this->request()->post($this->apiUrl("{$attemptId}/cancel"));
            }
        } catch (\Throwable $e) {
            Log::warning('Could not cancel a Midtrans attempt: ' . $e->getMessage(), ['order_id' => $attemptId]);
        }
    }

    private function request(): \Illuminate\Http\Client\PendingRequest
    {
        $url = $this->notificationUrl();

        return Http::timeout(20)->connectTimeout(5)->acceptJson()->asJson()->withBasicAuth((string) $this->serverKey, '')
            ->withHeaders($url ? ['X-Override-Notification' => $url] : []);
    }

    /**
     * Where Midtrans reports a payment. On a local computer there is no such address: the payment page then
     * asks Midtrans for the status itself.
     */
    public function notificationUrl(): ?string
    {
        if ($url = config('midtrans.notification_url')) {
            return $url;
        }
        $app = rtrim((string) config('app.url'), '/');

        return str_starts_with($app, 'https://') ? "{$app}/api/midtrans/notification" : null;
    }

    private function apiUrl(string $path): string
    {
        return ($this->isProduction ? 'https://api.midtrans.com/v2/' : 'https://api.sandbox.midtrans.com/v2/') . $path;
    }

    private function customerDetails(CheckoutOrder $order): array
    {
        [$firstName, $lastName] = array_pad(explode(' ', trim($order->name), 2), 2, '');

        return [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $order->email,
            'phone' => $order->phone,
        ];
    }

    private function methodDetails(string $method, ?string $cardToken, string $returnUrl): array
    {
        return match ($method) {
            'card' => ['payment_type' => 'credit_card', 'credit_card' => ['token_id' => $cardToken, 'authentication' => true]],
            'qris' => ['payment_type' => 'qris', 'qris' => ['acquirer' => 'gopay']],
            'gopay' => ['payment_type' => 'gopay', 'gopay' => ['enable_callback' => true, 'callback_url' => $returnUrl]],
            'shopeepay' => ['payment_type' => 'shopeepay', 'shopeepay' => ['callback_url' => $returnUrl]],
            'mandiri' => ['payment_type' => 'echannel', 'echannel' => ['bill_info1' => 'Payment for', 'bill_info2' => 'TriadGO order']],
            'indomaret', 'alfamart' => ['payment_type' => 'cstore', 'cstore' => ['store' => $method, 'message' => 'TriadGO order']],
            default => ['payment_type' => 'bank_transfer', 'bank_transfer' => ['bank' => $method]],
        };
    }

    /** The part of the answer of Midtrans that the customer needs */
    private function instructions(string $method, array $response): array
    {
        $actions = array_column($response['actions'] ?? [], 'url', 'name');

        return match ($method) {
            'card' => ['kind' => 'card', 'url' => $response['redirect_url'] ?? null],
            'qris', 'gopay' => ['kind' => 'qr', 'qr' => $actions['generate-qr-code'] ?? null, 'url' => $actions['deeplink-redirect'] ?? null],
            'shopeepay' => ['kind' => 'redirect', 'url' => $actions['deeplink-redirect'] ?? null],
            'mandiri' => ['kind' => 'code', 'codes' => ['Company code' => $response['biller_code'], 'Bill key' => $response['bill_key']]],
            'indomaret', 'alfamart' => ['kind' => 'code', 'codes' => ['Payment code' => $response['payment_code']]],
            default => ['kind' => 'code', 'codes' => [
                'Virtual account number' => $response['permata_va_number'] ?? $response['va_numbers'][0]['va_number'],
            ]],
        };
    }

    /**
     * Convert amount to IDR
     */
    private function convertToIDR($amount, $currency)
    {
        if ($currency === 'IDR') {
            return (int) round($amount);
        }

        // Simple conversion rates (in production, use live rates)
        $rates = [
            'USD' => 15000,
            'MYR' => 3500,
            'SGD' => 11000,
            'THB' => 420,
            'PHP' => 270,
            'VND' => 0.65,
            'BND' => 11000,
        ];

        $rate = $rates[$currency] ?? 15000; // Default to USD rate
        return (int) round($amount * $rate);
    }

    /**
     * Build item details for Midtrans
     */
    private function buildItemDetails(CheckoutOrder $order)
    {
        $items = [];
        $cartItems = $order->cart_items ?: [];

        // Add cart items
        foreach ($cartItems as $item) {
            $priceInIDR = $this->convertToIDR($item['price'], $order->currency);
            $items[] = [
                'id' => $item['product_id'] ?? 'PRODUCT-' . rand(1000, 9999),
                'price' => $priceInIDR,
                'quantity' => $item['quantity'] ?? 1,
                'name' => mb_substr($item['product_name'] ?? $item['name'] ?? 'Product', 0, 50), // Midtrans limit
                'brand' => 'TriadGO',
                'category' => 'Products',
                'merchant_name' => 'TriadGO'
            ];
        }

        // Add shipping cost if exists
        if ($order->shipping_cost > 0) {
            $shippingInIDR = $this->convertToIDR($order->shipping_cost, $order->currency);
            $items[] = [
                'id' => 'shipping',
                'price' => $shippingInIDR,
                'quantity' => 1,
                'name' => 'Shipping Cost',
                'brand' => 'TriadGO',
                'category' => 'Shipping'
            ];
        }

        // Add tax if exists
        if ($order->tax_amount > 0) {
            $taxInIDR = $this->convertToIDR($order->tax_amount, $order->currency);
            $items[] = [
                'id' => 'tax',
                'price' => $taxInIDR,
                'quantity' => 1,
                'name' => 'Tax',
                'brand' => 'TriadGO',
                'category' => 'Tax'
            ];
        }

        return $items;
    }

    /**
     * Handle notification from Midtrans webhook
     */
    public function handleNotification($notificationData)
    {
        try {
            // Extract notification data
            $orderId = $notificationData['order_id'] ?? null;
            $transactionStatus = $notificationData['transaction_status'] ?? null;
            $fraudStatus = $notificationData['fraud_status'] ?? null;
            $transactionId = $notificationData['transaction_id'] ?? null;
            $paymentType = $notificationData['payment_type'] ?? null;
            
            // Enhanced logging for better debugging
            Log::info('Processing Midtrans notification', [
                'order_id' => $orderId,
                'transaction_status' => $transactionStatus,
                'fraud_status' => $fraudStatus,
                'payment_type' => $paymentType,
                'transaction_id' => $transactionId
            ]);

            // Validate required data
            if (!$orderId || !$transactionStatus) {
                Log::error('Missing required notification data', $notificationData);
                return false;
            }

            // Each attempt has its own ID: "<order id>-P<number>"
            $order = CheckoutOrder::where('order_id', preg_replace('/-P\d+$/', '', $orderId))->first();
            
            if (!$order) {
                Log::warning('Order not found for notification', ['order_id' => $orderId]);
                return false;
            }

            $order->applyMidtransStatus($notificationData);

            if ($order->status === 'paid' && in_array($transactionStatus, ['settlement', 'capture'])
                && $order->payment_gateway_transaction_id && $order->payment_gateway_transaction_id !== $transactionId) {
                Log::alert('Order was paid twice, refund the second payment', ['order_id' => $orderId, 'transaction_id' => $transactionId]);
            }

            // Log successful processing for dashboard sync
            Log::info('Notification processed successfully for dashboard sync', [
                'order_id' => $orderId,
                'transaction_status' => $transactionStatus,
                'payment_type' => $paymentType,
                'processed_at' => now()->toISOString(),
                'merchant_id' => config('midtrans.merchant_id')
            ]);

            return true;

        } catch (\Exception $e) {
            Log::error('Midtrans notification handling error', [
                'error' => $e->getMessage(),
                'data' => $notificationData,
                'trace' => $e->getTraceAsString()
            ]);
            return false;
        }
    }

    /**
     * Get transaction status from Midtrans
     */
    public function getTransactionStatus($orderId)
    {
        try {
            $response = $this->request()->get($this->apiUrl("{$orderId}/status"));

            if ($response->successful()) {
                return $response->json();
            } elseif ($response->status() === 404) {
                // Midtrans knows no payment attempt for this order
                return ['status_code' => '404'];
            } else {
                Log::error('Failed to get transaction status', [
                    'order_id' => $orderId,
                    'status' => $response->status(),
                    'body' => $response->body()
                ]);
                return null;
            }

        } catch (\Exception $e) {
            Log::error('Error getting transaction status: ' . $e->getMessage());
            return null;
        }
    }
}
