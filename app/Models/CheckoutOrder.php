<?php

namespace App\Models;

use App\Services\SeaRoute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * @property string $order_id
 * @property float $total_amount
 * @property string $currency
 * @property string $status
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string $address
 * @property string $city
 * @property string $state
 * @property string $zip_code
 * @property string $country
 * @property string $payment_method
 * @property string|null $payment_gateway_order_id
 * @property string|null $payment_gateway_transaction_id
 * @property array|null $payment_details
 * @property array $cart_items
 * @property float $subtotal
 * @property float $shipping_cost
 * @property float $tax_amount
 * @property string|null $coupon_code
 * @property float $discount_amount
 * @property string|null $notes
 * @property \Carbon\Carbon|null $payment_completed_at
 * @property-read string $formatted_total
 * @property-read string $full_name
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CheckoutOrder extends Model
{
    use HasFactory;

    // How long the customer has to finish a payment (also sent to Midtrans)
    public const PAYMENT_WINDOW_MINUTES = 60;

    protected $fillable = [
        'user_id',
        'order_id',
        'invoice_code',
        'tracking_number',
        'total_amount',
        'currency',
        'status',
        'shipping_status',
        'payment_status',
        'name',
        'email',
        'phone',
        'address',
        'city',
        'state',
        'zip_code',
        'country',
        'payment_method',
        'payment_gateway_order_id',
        'payment_gateway_transaction_id',
        'payment_details',
        'cart_items',
        'subtotal',
        'shipping_cost',
        'tax_amount',
        'coupon_code',
        'discount_amount',
        'notes',
        'payment_completed_at',
        'sea_route',
        'port_log',
    ];

    protected $casts = [
        'sea_route' => 'array',
        'port_log' => 'array',
        'cart_items' => 'array',
        'payment_details' => 'array',
        'total_amount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'payment_completed_at' => 'datetime'
    ];

    protected $dates = [
        'payment_completed_at'
    ];

    // Relationships
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function cartItems()
    {
        return $this->hasMany(Cart::class, 'user_id', 'user_id');
    }

    // Generate unique order ID
    public static function generateOrderId()
    {
        do {
            $orderId = 'TG-' . now()->format('Ymd') . '-' . strtoupper(uniqid());
        } while (static::where('order_id', $orderId)->exists());

        return $orderId;
    }

    // Check if order is paid
    public function isPaid()
    {
        return $this->status === 'paid';
    }

    /**
     * Mark order as paid. Safe to call more than once: webhook, status sync and the success page
     * can all arrive at the same time, but the stock is only reduced once.
     */
    public function markAsPaid($transactionId = null, $paymentDetails = [])
    {
        $processed = DB::transaction(function () use ($transactionId, $paymentDetails) {
            $locked = static::whereKey($this->getKey())->lockForUpdate()->first();

            // "refunded" is final: a repeated old notification must not make it paid again
            if (!$locked || in_array($locked->status, ['paid', 'refunded'])) {
                return false;
            }

            $this->setRawAttributes($locked->getAttributes(), true);
            $this->update([
                'status' => 'paid',
                'payment_status' => 'paid',
                'shipping_status' => $this->shipping_status === 'pending' ? 'processing' : $this->shipping_status,
                'payment_gateway_transaction_id' => $transactionId,
                'payment_details' => array_merge($this->payment_details ?? [], $paymentDetails),
                'payment_completed_at' => now(),
            ]);
            $this->reduceProductStock();

            return true;
        });

        if (!$processed) {
            $this->refresh();
            return;
        }

        $this->clearUserCart();
        $this->sendStockUpdateNotifications();
        $this->sendPaymentSuccessEmail();

        Log::info('Order marked as paid', ['order_id' => $this->order_id]);
    }

    /**
     * Apply a transaction status reported by Midtrans (webhook or status API).
     * A paid order is never moved back by a late "pending"/"expire" message.
     */
    public function applyMidtransStatus(array $data): void
    {
        $status = $data['transaction_status'] ?? null;
        $isPaid = $status === 'settlement'
            || ($status === 'capture' && ($data['fraud_status'] ?? 'accept') === 'accept');

        if ($isPaid) {
            $this->markAsPaid($data['transaction_id'] ?? null, array_filter([
                'midtrans_transaction_id' => $data['transaction_id'] ?? null,
                'payment_type' => $data['payment_type'] ?? null,
                'transaction_time' => $data['transaction_time'] ?? null,
                'verified_at' => now()->toIso8601String(),
            ]));
            return;
        }

        if (in_array($status, ['refund', 'chargeback'])) {
            $this->updateStatus('refunded', "Midtrans: {$status}");
            return;
        }

        // A payment attempt from our own payment page ("...-P2") that did not work out: the order stays open and the
        // customer can choose another method. Messages about an earlier attempt are ignored.
        if (preg_match('/-P\d+$/', $data['order_id'] ?? '') && in_array($status, ['deny', 'failure', 'cancel', 'expire'])) {
            if ($this->status === 'pending' && $data['order_id'] === $this->payment_gateway_order_id) {
                $this->update([
                    'status' => $this->paymentExpiresAt()->isPast() ? 'expired' : 'pending',
                    'payment_details' => array_merge($this->payment_details ?? [], ['charge' => null]),
                ]);
            }
            return;
        }

        $newStatus = [
            'deny' => 'failed',
            'failure' => 'failed',
            'expire' => 'expired',
            'cancel' => 'cancelled',
        ][$status] ?? null;

        if ($newStatus && $this->status === 'pending') {
            $this->update(['status' => $newStatus]);
        }
    }

    public function paymentExpiresAt(): \Carbon\CarbonInterface
    {
        return $this->created_at->copy()->addMinutes(self::PAYMENT_WINDOW_MINUTES);
    }

    /** Link to the payment page. Signed, so it also works in the app, where the browser is not logged in. */
    public function paymentUrl(): ?string
    {
        return $this->status === 'pending'
            ? \Illuminate\Support\Facades\URL::temporarySignedRoute('payment.show', now()->addHours(2), ['orderId' => $this->order_id])
            : null;
    }

    /**
     * Sync payment status with Midtrans API if order is pending
     */
    public function syncPaymentWithMidtrans()
    {
        if ($this->status !== 'pending') {
            return;
        }

        try {
            $data = app(\App\Services\MidtransHttpService::class)->getTransactionStatus($this->payment_gateway_order_id ?: $this->order_id);

            if (!is_array($data)) {
                return; // Midtrans unreachable: keep the current status
            }

            $this->applyMidtransStatus($data);

            // No payment is running at Midtrans and the payment window has passed
            if ($this->status === 'pending'
                && ($data['transaction_status'] ?? null) !== 'pending'
                && (isset($data['transaction_status']) || ($data['status_code'] ?? null) === '404')
                && $this->paymentExpiresAt()->isPast()) {
                $this->update(['status' => 'expired']);
            }
        } catch (\Exception $e) {
            Log::warning('Failed to sync payment with Midtrans: ' . $e->getMessage());
        }
    }

    /**
     * Ask Midtrans about orders whose payment window has passed, so they don't stay "pending" forever.
     * Limited per call to keep the page fast.
     */
    public static function refreshStalePayments(?int $userId = null, int $limit = 3): void
    {
        static::where('status', 'pending')
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->where('created_at', '<', now()->subMinutes(self::PAYMENT_WINDOW_MINUTES))
            ->latest('id')->limit($limit)->get()
            ->each->syncPaymentWithMidtrans();
    }

    public static function statusCountsFor(int $userId): array
    {
        $counts = static::where('user_id', $userId)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')->pluck('count', 'status')->all();

        return ['all' => array_sum($counts)] + $counts
            + array_fill_keys(['pending', 'paid', 'failed', 'cancelled', 'expired', 'refunded'], 0);
    }

    /**
     * True when the user has paid for this product (needed to write a review)
     */
    public static function hasPurchased(int $userId, int $productId): bool
    {
        return static::where('user_id', $userId)->where('status', 'paid')->get(['id', 'cart_items'])
            ->contains(fn ($order) => collect($order->cart_items)->contains('product_id', $productId));
    }

    /**
     * True when the product appears in any order, so its record must be kept
     */
    public static function containsProduct(array $productIds): bool
    {
        return static::query()->get(['id', 'cart_items'])
            ->contains(fn ($order) => collect($order->cart_items)->pluck('product_id')->intersect($productIds)->isNotEmpty());
    }

    /**
     * True when the user may open this order: the buyer, an admin, or an exporter who sold an item in it
     */
    public function isVisibleTo(User $user): bool
    {
        if ($user->role === 'admin' || $this->user_id === $user->user_id) {
            return true;
        }

        return $user->role === 'ekspor' && $this->itemsSoldBy($user) !== [];
    }

    /**
     * Order lines ready to display: older orders used other key names and never stored an image
     */
    public function displayItems(?array $items = null): array
    {
        $items ??= $this->cart_items ?? [];
        $products = Product::whereIn('product_id', collect($items)->pluck('product_id')->filter())
            ->get(['product_id', 'product_image', 'user_id'])->keyBy('product_id');

        return array_map(function ($item) use ($products) {
            $image = $item['product_image'] ?? $item['image'] ?? null;
            $product = $products->get($item['product_id'] ?? null) ?? new Product(['product_image' => $image]);
            $quantity = (int) ($item['quantity'] ?? 1);
            $price = (float) ($item['price'] ?? 0);

            return [
                'product_id' => $item['product_id'] ?? null,
                'name' => $item['product_name'] ?? $item['name'] ?? 'Product',
                'sku' => $item['product_sku'] ?? $item['sku'] ?? null,
                'origin' => $item['country_of_origin'] ?? $item['origin'] ?? null,
                'weight' => $item['weight'] ?? null,
                'quantity' => $quantity,
                'price' => $price,
                'total' => round($price * $quantity, 2),
                'image_url' => $product->image_url,
            ];
        }, array_values($items));
    }

    /**
     * Format an amount in the currency of this order
     */
    public function money($amount): string
    {
        $symbol = ['USD' => '$', 'IDR' => 'Rp '][$this->currency] ?? $this->currency . ' ';

        return $symbol . number_format((float) $amount, $this->currency === 'IDR' ? 0 : 2);
    }

    /**
     * The order lines that belong to this exporter
     */
    public function itemsSoldBy(User $exporter): array
    {
        $ids = collect($this->cart_items ?? [])->pluck('product_id')->filter();
        $owned = Product::whereIn('product_id', $ids)
            ->where('user_id', $exporter->user_id)
            ->pluck('product_id')->all();

        return array_values(array_filter(
            $this->cart_items ?? [],
            fn ($item) => in_array($item['product_id'] ?? null, $owned)
        ));
    }

    /**
     * Tell the buyer that the payment was successful, with an optional copy to the shop (MAIL_ORDER_COPY).
     * Sent after the response, so a slow mail server never delays the payment page or the answer to Midtrans.
     */
    private function sendPaymentSuccessEmail(): void
    {
        defer(function () {
            try {
                Mail::to($this->email, $this->name)
                    ->bcc(array_filter([config('mail.order_copy')]))
                    ->send(new \App\Mail\PaymentReceived($this));
            } catch (\Throwable $e) {
                Log::error('Payment email could not be sent: ' . $e->getMessage(), ['order_id' => $this->order_id]);
            }
        })->always();
    }

    /**
     * Clear user cart after successful payment
     */
    public function clearUserCart()
    {
        try {
            if ($this->user_id) {
                // Only remove what was bought: the customer may have started a new cart meanwhile
                \App\Models\Cart::where('user_id', $this->user_id)
                    ->whereIn('product_id', collect($this->cart_items ?? [])->pluck('product_id')->filter())
                    ->delete();
                Log::info('User cart cleared after successful payment', [
                    'order_id' => $this->order_id,
                    'user_id' => $this->user_id
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Error clearing user cart', [
                'order_id' => $this->order_id,
                'user_id' => $this->user_id,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Reduce product stock based on cart items in the order.
     * Records what was really taken, so a later refund restores exactly that amount.
     */
    public function reduceProductStock()
    {
        if (!empty($this->payment_details['stock_reduced'])) {
            return;
        }

        DB::transaction(function () {
            $reductions = [];
            $shortages = [];

            foreach (collect($this->cart_items ?? [])->sortBy('product_id') as $item) {
                $quantity = (int) ($item['quantity'] ?? 0);
                $product = Product::whereKey($item['product_id'] ?? null)->lockForUpdate()->first();

                if (!$product || $quantity < 1) {
                    continue;
                }

                $taken = min($quantity, max(0, $product->stock_quantity));
                $product->update(['stock_quantity' => $product->stock_quantity - $taken]);

                $reductions[] = [
                    'product_id' => $product->product_id,
                    'product_name' => $product->product_name,
                    'quantity_reduced' => $taken,
                    'new_stock' => $product->stock_quantity,
                ];

                if ($taken < $quantity) {
                    $shortages[] = ['product_id' => $product->product_id, 'missing' => $quantity - $taken];
                    Log::warning('Order paid but stock is insufficient', [
                        'order_id' => $this->order_id,
                        'product_id' => $product->product_id,
                        'missing' => $quantity - $taken,
                    ]);
                }
            }

            $this->update(['payment_details' => array_merge($this->payment_details ?? [], [
                'stock_reduced' => true,
                'stock_reduced_at' => now()->toIso8601String(),
                'stock_reductions' => $reductions,
                'stock_shortages' => $shortages,
            ])]);
        });
    }

    /**
     * Send stock update notifications to eksportir
     */
    private function sendStockUpdateNotifications()
    {
        try {
            // Get cart items from the order
            $cartItems = $this->cart_items;
            
            if (!$cartItems || !is_array($cartItems)) {
                return;
            }

            // Group products by eksportir
            $produktByEksportir = [];
            
            foreach ($cartItems as $item) {
                $productId = $item['product_id'] ?? null;
                
                if (!$productId) continue;
                
                $product = \App\Models\Product::where('product_id', $productId)->first();
                
                if (!$product) continue;
                
                $eksportirUserId = $product->user_id;
                
                if (!isset($produktByEksportir[$eksportirUserId])) {
                    $produktByEksportir[$eksportirUserId] = [];
                }
                
                $produktByEksportir[$eksportirUserId][] = [
                    'product_name' => $product->product_name,
                    'quantity_sold' => $item['quantity'],
                    'new_stock' => $product->stock_quantity,
                    'missing' => collect($this->payment_details['stock_shortages'] ?? [])
                        ->firstWhere('product_id', $product->product_id)['missing'] ?? 0,
                ];
            }

            // Send notification to each eksportir
            foreach ($produktByEksportir as $eksportirUserId => $products) {
                $productNames = array_map(function($p) {
                    return $p['product_name'] . ' (sold: ' . $p['quantity_sold'] . ', left: ' . $p['new_stock'] . ')'
                        . ($p['missing'] > 0 ? ' - STOCK SHORT BY ' . $p['missing'] : '');
                }, $products);
                
                $message = $this->name . ' bought your product: ' . implode(', ', $productNames);

                \App\Models\Notification::createNotification(
                    $eksportirUserId,
                    'Product Sold',
                    $message,
                    \App\Models\Notification::TYPE_STOCK_UPDATE,
                    $this->order_id,
                    'checkout_order'
                );
            }

            Log::info('Stock update notifications sent', [
                'order_id' => $this->order_id,
                'eksportir_count' => count($produktByEksportir)
            ]);

        } catch (\Exception $e) {
            Log::error('Error sending stock update notifications', [
                'order_id' => $this->order_id,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Give back the stock that was taken for this order (cancelled or refunded after payment)
     */
    public function restoreProductStock()
    {
        if (empty($this->payment_details['stock_reduced'])) {
            return;
        }

        DB::transaction(function () {
            foreach ($this->payment_details['stock_reductions'] ?? [] as $reduction) {
                Product::whereKey($reduction['product_id'])->increment('stock_quantity', $reduction['quantity_reduced']);
            }

            $this->update(['payment_details' => array_merge($this->payment_details, [
                'stock_reduced' => false,
                'stock_restored_at' => now()->toIso8601String(),
            ])]);
        });
    }

    /**
     * Mark order as cancelled and restore stock
     */
    public function markAsCancelled($reason = null)
    {
        // Restore stock before marking as cancelled
        $this->restoreProductStock();

        $this->update([
            'status' => 'cancelled',
            'payment_status' => 'cancelled', // 🔧 PERBAIKAN: Sinkronkan payment_status
            'payment_details' => array_merge($this->payment_details ?? [], [
                'cancelled_at' => now(),
                'cancellation_reason' => $reason
            ])
        ]);

        Log::info('Order marked as cancelled', [
            'order_id' => $this->order_id,
            'reason' => $reason
        ]);
    }

    /**
     * Mark order as refunded and restore stock
     */
    public function markAsRefunded($refundDetails = [])
    {
        // Restore stock before marking as refunded
        $this->restoreProductStock();

        $this->update([
            'status' => 'refunded',
            'payment_status' => 'refunded', // 🔧 PERBAIKAN: Sinkronkan payment_status
            'payment_details' => array_merge($this->payment_details ?? [], [
                'refunded_at' => now(),
                'refund_details' => $refundDetails
            ])
        ]);

        Log::info('Order marked as refunded', [
            'order_id' => $this->order_id,
            'refund_details' => $refundDetails
        ]);
    }

    // Get formatted total amount
    public function getFormattedTotalAttribute()
    {
        $symbols = [
            'USD' => '$',
            'IDR' => 'Rp ',
            'MYR' => 'RM ',
            'SGD' => 'S$',
            'THB' => '฿',
            'PHP' => '₱',
            'VND' => '₫',
            'BND' => 'B$',
            'LAK' => '₭',
            'KHR' => '៛',
            'MMK' => 'K'
        ];

        $symbol = $symbols[$this->currency] ?? '$';
        return $symbol . number_format($this->total_amount, 2);
    }

    // Human readable shipping status
    public function getShippingLabelAttribute(): string
    {
        return [
            'pending' => 'Waiting for payment',
            'processing' => 'Processing',
            'shipped' => 'Shipped',
            'in_transit' => 'In Transit',
            'delivered' => 'Delivered',
            'returned' => 'Returned',
        ][$this->shipping_status] ?? ucfirst((string) $this->shipping_status);
    }

    // Get customer full name
    public function getFullNameAttribute()
    {
        return $this->name;
    }

    /**
     * Process stock reduction for orders that were manually marked as paid
     * This method can be called to fix orders that were updated directly in database
     */
    public static function processManuallyPaidOrders()
    {
        $orders = self::where('status', 'paid')
            ->whereNull('payment_completed_at')
            ->get();

        $processedCount = 0;
        
        foreach ($orders as $order) {
            Log::info('Processing manually paid order', ['order_id' => $order->order_id]);
            
            // Set payment completed time
            $order->update(['payment_completed_at' => now()]);
            
            // Process stock reduction and cart clearing
            $order->reduceProductStock();
            $order->clearUserCart();
            
            $processedCount++;
        }

        Log::info('Processed manually paid orders', ['count' => $processedCount]);
        
        return $processedCount;
    }

    /**
     * Update order status manually (for admin/exportir use)
     */
    public function updateStatus($newStatus, $reason = null, $updateShippingStatus = true)
    {
        $oldStatus = $this->status;
        
        // Validate status
        $validStatuses = ['pending', 'paid', 'failed', 'cancelled', 'expired', 'refunded', 'processing'];
        if (!in_array($newStatus, $validStatuses)) {
            throw new \InvalidArgumentException("Invalid status: {$newStatus}");
        }
        
        // Update status
        $this->status = $newStatus;
        $this->payment_status = $newStatus;
        
        // Update related fields based on new status
        switch ($newStatus) {
            case 'paid':
                if (!$this->payment_completed_at) {
                    $this->payment_completed_at = now();
                }
                if ($updateShippingStatus && $this->shipping_status === 'pending') {
                    $this->shipping_status = 'processing';
                }
                break;
                
            case 'failed':
            case 'cancelled':
            case 'expired':
            case 'refunded':
                $this->payment_completed_at = $newStatus === 'refunded' ? $this->payment_completed_at : null;
                if ($updateShippingStatus && $newStatus !== 'refunded') {
                    $this->shipping_status = 'pending';
                }
                break;
        }
        
        // Add status change to payment details
        $statusChangeLog = [
            'status_changed_at' => now(),
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'reason' => $reason,
            'changed_by' => 'manual_update'
        ];
        
        $paymentDetails = $this->payment_details ?? [];
        $paymentDetails['status_changes'][] = $statusChangeLog;
        $this->payment_details = $paymentDetails;
        
        $this->save();
        
        // Handle stock based on status change
        if ($oldStatus !== 'paid' && $newStatus === 'paid') {
            // Reduce stock when changing to paid
            $this->reduceProductStock();
            $this->clearUserCart();
            $this->sendStockUpdateNotifications();
            $this->sendPaymentSuccessEmail();
        } elseif ($oldStatus === 'paid' && $newStatus !== 'paid') {
            // Restore stock when changing from paid to other status
            $this->restoreProductStock();
        }
        
        Log::info('Order status updated manually', [
            'order_id' => $this->order_id,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'reason' => $reason,
            'payment_completed_at' => $this->payment_completed_at,
            'shipping_status' => $this->shipping_status
        ]);
        
        return $this;
    }

    /**
     * Sea route of this order, from the country of the first product to the country of the buyer.
     * Null when no ship is needed or a country is unknown.
     */
    public function seaRoute(): ?array
    {
        if ($this->sea_route) {
            return $this->sea_route;
        }

        $item = $this->cart_items[0] ?? [];
        $origin = $item['country_of_origin'] ?? $item['origin'] ?? null;

        if (!SeaRoute::isoCode($origin)) {
            $origin = Product::with('user')->find($item['product_id'] ?? null)?->user?->country;
        }

        return app(SeaRoute::class)->between($origin, $this->country);
    }

    /**
     * What the tracking map shows: the route, the ports with the time the ship was reported there,
     * and "current", the index of the last port it reached.
     */
    public function voyage(): ?array
    {
        if ($this->status !== 'paid' || $this->shipping_status === 'returned' || !($route = $this->seaRoute())) {
            return null;
        }

        $times = array_column($this->port_log ?? [], 'at', 'code');
        $last = count($route['ports']) - 1;
        $current = 0;

        foreach ($route['ports'] as $i => $port) {
            $route['ports'][$i]['reached_at'] = $times[$port['code']] ?? null;
            if (isset($times[$port['code']])) {
                $current = $i;
            }
        }
        if ($this->shipping_status === 'delivered') {
            $current = $last;
        }

        $at = $route['ports'][$current]['name'] . ', ' . $route['ports'][$current]['country'];

        return $route + [
            'title' => "{$route['ports'][0]['name']} to {$route['ports'][$last]['name']}",
            'order_id' => $this->order_id,
            'current' => $current,
            'example' => false,
            'status' => match (true) {
                $this->shipping_status === 'delivered' => "Delivered. The ship arrived at {$at}",
                in_array($this->shipping_status, ['pending', 'processing']) => "Being prepared for departure from {$at}",
                $current === 0 => "Departed from {$at}",
                default => "Arrived at {$at}",
            },
        ];
    }

    /**
     * Record that the ship reached a port. Ports before it that were not reported stay without a time.
     */
    private function logPort(array $port): void
    {
        $this->port_log = [...($this->port_log ?? []), ['code' => $port['code'], 'at' => now()->toIso8601String()]];
    }

    /**
     * The exporter reports the ship at one of the next ports of the route
     */
    public function arriveAtPort(string $code, ?string $reason = null): void
    {
        $voyage = $this->voyage();
        $index = array_search($code, array_column($voyage['ports'] ?? [], 'code'), true);

        if ($index === false || $index <= $voyage['current']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['port' => 'Choose a port that the ship has not reached yet.']);
        }

        $this->logPort($voyage['ports'][$index]);
        $this->updateShippingStatus('in_transit', $reason);
    }

    /**
     * Update shipping status
     */
    public function updateShippingStatus($newShippingStatus, $reason = null)
    {
        $oldShippingStatus = $this->shipping_status;
        
        // Validate shipping status
        $validShippingStatuses = ['pending', 'processing', 'shipped', 'in_transit', 'delivered', 'returned'];
        if (!in_array($newShippingStatus, $validShippingStatuses)) {
            throw new \InvalidArgumentException("Invalid shipping status: {$newShippingStatus}");
        }
        
        $this->shipping_status = $newShippingStatus;

        // From departure on the route is fixed, even when the product or our lanes change later
        if (in_array($newShippingStatus, ['shipped', 'in_transit', 'delivered']) && !$this->sea_route && ($route = $this->seaRoute())) {
            $this->sea_route = $route;
            if (!$this->port_log) {
                $this->logPort($route['ports'][0]);
            }
        }
        
        // Add shipping status change to payment details
        $shippingChangeLog = [
            'shipping_status_changed_at' => now(),
            'old_shipping_status' => $oldShippingStatus,
            'new_shipping_status' => $newShippingStatus,
            'reason' => $reason,
            'changed_by' => 'manual_update'
        ];
        
        $paymentDetails = $this->payment_details ?? [];
        $paymentDetails['shipping_changes'][] = $shippingChangeLog;
        $this->payment_details = $paymentDetails;
        
        $this->save();
        
        Log::info('Order shipping status updated manually', [
            'order_id' => $this->order_id,
            'old_shipping_status' => $oldShippingStatus,
            'new_shipping_status' => $newShippingStatus,
            'reason' => $reason
        ]);
        
        return $this;
    }

    /**
     * Boot method for automatic payment_status synchronization
     */
    protected static function boot()
    {
        parent::boot();
        
        // Auto-sync payment_status dengan status setiap kali status berubah
        static::updating(function ($model) {
            // Jika status berubah, sync payment_status
            if ($model->isDirty('status')) {
                $oldStatus = $model->getOriginal('status');
                $newStatus = $model->status;
                
                // Set payment_status to match status
                $model->payment_status = $newStatus;
                
                Log::info('Auto-syncing payment_status with status', [
                    'order_id' => $model->order_id,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'payment_status' => $model->payment_status
                ]);
            }
        });
        
        // Log when creating new order
        static::creating(function ($model) {
            // Ensure payment_status matches status on creation
            if ($model->status && !$model->payment_status) {
                $model->payment_status = $model->status;
                
                Log::info('Setting initial payment_status to match status', [
                    'order_id' => $model->order_id ?? 'NEW',
                    'status' => $model->status,
                    'payment_status' => $model->payment_status
                ]);
            }
        });
    }
}