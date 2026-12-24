<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\CheckoutOrder;
use App\Models\Notification;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;

class EksportirTransactionController extends Controller
{
    /**
     * Display transactions for eksportir's products
     */
    public function index(Request $request)
    {
        $eksportir = Auth::user();
        
        // Get all product IDs owned by this eksportir
        $productIds = Product::where('user_id', $eksportir->user_id)
                            ->pluck('product_id')
                            ->toArray();
          
        // Load all orders ONCE (only the columns needed) and keep those that contain
        // this eksportir's products. Previously the full orders table was loaded 9 times
        // (1x here + 4x payment status counts + 4x shipping status counts).
        $eksportirOrders = CheckoutOrder::orderBy('created_at', 'desc')
            ->get(['id', 'status', 'shipping_status', 'cart_items'])
            ->filter(fn ($order) => $this->orderContainsProducts($order, $productIds));

        $filteredOrderIds = $eksportirOrders->pluck('id')->all();
        
        // Now get paginated results from filtered order IDs
        $query = CheckoutOrder::whereIn('id', $filteredOrderIds)
                              ->orderBy('created_at', 'desc');
        
        // Filter by shipping status if provided
        if ($request->has('shipping_status') && $request->shipping_status !== 'all') {
            $query->where('shipping_status', $request->shipping_status);
        }
        
        // Filter by payment status if provided
        if ($request->has('payment_status') && $request->payment_status !== 'all') {
            $query->where('status', $request->payment_status);
        }
        
        // Search by order ID or customer name
        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('order_id', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%");
            });
        }
        
        $orders = $query->paginate(10)->withQueryString();
        
        // Calculate payment status counts and shipping status counts
        $paymentStatusCounts = $this->countOrdersByStatus($eksportirOrders, 'status', ['pending', 'paid', 'failed', 'cancelled']);
        $shippingStatusCounts = $this->countOrdersByStatus($eksportirOrders, 'shipping_status', ['processing', 'shipped', 'in_transit', 'delivered']);

        // Passed to the view so it doesn't re-query the product IDs for every table row
        $eksportirProductIds = $productIds;
        
        return view('eksportir.transactions.index', compact('orders', 'paymentStatusCounts', 'shippingStatusCounts', 'eksportirProductIds'));
    }
    
    /**
     * Show specific transaction for eksportir
     */
    public function show($orderId)
    {
        [$order, $eksportirItems] = $this->findSoldOrder($orderId);
        $order->syncPaymentWithMidtrans();

        return view('eksportir.transactions.show', compact('order', 'eksportirItems'));
    }

    /**
     * Move the shipping status one or more steps forward. Only possible for paid orders;
     * the payment status itself is only ever set by Midtrans (or an admin).
     */
    public function updateShippingStatus(Request $request, $orderId)
    {
        $request->validate([
            'shipping_status' => 'required|string|in:processing,shipped,in_transit,delivered',
            'port' => 'nullable|string|max:5',
            'reason' => 'nullable|string|max:255'
        ]);

        [$order] = $this->findSoldOrder($orderId);

        if ($order->status !== 'paid') {
            return response()->json([
                'success' => false,
                'message' => 'The order has not been paid yet, so it cannot be shipped.'
            ], 422);
        }

        $reason = $request->reason ?: 'Status updated by exporter ' . Auth::user()->name;

        // The ship arrived at the next port: it can still be "in transit", only the place changes
        if ($request->filled('port')) {
            if (!in_array($order->shipping_status, ['shipped', 'in_transit'])) {
                return response()->json(['success' => false, 'message' => 'The ship has not departed yet.'], 422);
            }

            $order->arriveAtPort($request->port, $reason);
            $voyage = $order->voyage();
            $port = $voyage['ports'][$voyage['current']];

            Notification::createNotification(
                $order->user_id,
                "Ship arrived at {$port['name']}",
                "Order {$order->order_id} is now at {$port['name']}, {$port['country']} (port " . ($voyage['current'] + 1) . ' of ' . count($voyage['ports']) . ').',
                Notification::TYPE_ORDER_STATUS,
                $order->order_id,
                'order'
            );

            return response()->json(['success' => true, 'message' => "Arrival at {$port['name']} reported.", 'new_status' => $order->shipping_status]);
        }

        // "pending" is the state before processing
        $steps = ['pending', 'processing', 'shipped', 'in_transit', 'delivered'];

        if (array_search($request->shipping_status, $steps) <= array_search($order->shipping_status, $steps)) {
            return response()->json([
                'success' => false,
                'message' => 'The shipping status can only move forward.'
            ], 422);
        }

        $order->updateShippingStatus($request->shipping_status, $reason);

        Notification::createNotification(
            $order->user_id,
            'Order ' . $order->shipping_label,
            "Your order {$order->order_id} is now: {$order->shipping_label}.",
            Notification::TYPE_ORDER_STATUS,
            $order->order_id,
            'order'
        );

        return response()->json([
            'success' => true,
            'message' => 'Shipping status updated.',
            'new_status' => $order->shipping_status
        ]);
    }

    /**
     * The order plus the items in it that this exporter sold; 404 when they sold none
     */
    private function findSoldOrder(string $orderId): array
    {
        $order = CheckoutOrder::where('order_id', $orderId)->firstOrFail();
        $items = $order->itemsSoldBy(Auth::user());
        abort_if($items === [], 404);

        return [$order, $items];
    }

    /**
     * Check whether an order contains at least one of the given product IDs
     */
    private function orderContainsProducts($order, array $productIds): bool
    {
        if ($order->cart_items && is_array($order->cart_items)) {
            foreach ($order->cart_items as $item) {
                if (isset($item['product_id']) && in_array($item['product_id'], $productIds)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Count (already filtered) orders per status value, computed in memory.
     * Comparison mirrors MySQL's case-insensitive collation used by the previous WHERE queries.
     */
    private function countOrdersByStatus($orders, string $column, array $statuses): array
    {
        $counts = ['all' => 0];

        foreach ($statuses as $status) {
            $count = $orders->filter(
                fn ($order) => strtolower(rtrim((string) $order->{$column})) === $status
            )->count();

            $counts[$status] = $count;
            $counts['all'] += $count;
        }

        return $counts;
    }
}
