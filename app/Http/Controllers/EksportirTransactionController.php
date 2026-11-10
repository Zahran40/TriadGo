<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\CheckoutOrder;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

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
        
        $orders = $query->paginate(10);
        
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
        $eksportir = Auth::user();
        
        // Get eksportir's product IDs
        $productIds = Product::where('user_id', $eksportir->user_id)
                            ->pluck('product_id')
                            ->toArray();
        
        $order = CheckoutOrder::where('order_id', $orderId)
                              ->firstOrFail();
                              
        // Sync status with Midtrans API if it is pending
        $order->syncPaymentWithMidtrans();
        
        if ($order->status !== 'paid') {
            abort(403, 'Order ini belum dibayar (status: ' . $order->status . ').');
        }
        
        // Verify this order contains eksportir's products
        $hasEksportirProducts = false;
        $eksportirItems = [];
        
        if ($order->cart_items && is_array($order->cart_items)) {
            foreach ($order->cart_items as $item) {
                if (isset($item['product_id']) && in_array($item['product_id'], $productIds)) {
                    $hasEksportirProducts = true;
                    $eksportirItems[] = $item;
                }
            }
        }
        
        if (!$hasEksportirProducts) {
            abort(403, 'You do not have products in this order.');
        }
        
        return view('eksportir.transactions.show', compact('order', 'eksportirItems'));
    }
    
    /**
     * Update shipping status
     */
    public function updateShippingStatus(Request $request, $orderId)
    {
        $request->validate([
            'shipping_status' => 'required|string|in:processing,shipped,in_transit,delivered',
            'reason' => 'nullable|string|max:255'
        ]);
        
        $eksportir = Auth::user();
        
        // Verify eksportir has products in this order
        $productIds = Product::where('user_id', $eksportir->user_id)
                            ->pluck('product_id')
                            ->toArray();
        
        $order = CheckoutOrder::where('order_id', $orderId)
                              ->firstOrFail();
        
        // Verify order contains eksportir's products
        $hasEksportirProducts = false;
        if ($order->cart_items && is_array($order->cart_items)) {
            foreach ($order->cart_items as $item) {
                if (isset($item['product_id']) && in_array($item['product_id'], $productIds)) {
                    $hasEksportirProducts = true;
                    break;
                }
            }
        }
        
        if (!$hasEksportirProducts) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have products in this order.'
            ], 403);
        }

        // Validate forward-only status progression
        $statusOrder = ['processing', 'shipped', 'in_transit', 'delivered'];
        $currentStatusIndex = array_search($order->shipping_status, $statusOrder);
        $newStatusIndex = array_search($request->shipping_status, $statusOrder);
        
        if ($newStatusIndex <= $currentStatusIndex) {
            return response()->json([
                'success' => false,
                'message' => 'Status pengiriman hanya dapat diubah maju, tidak dapat mundur ke status sebelumnya.'
            ], 400);
        }
        
        try {
            $reason = $request->reason ?: "Status updated by eksportir {$eksportir->name}";
            $order->updateShippingStatus($request->shipping_status, $reason);
            
            Log::info('Shipping status updated by eksportir', [
                'order_id' => $orderId,
                'eksportir_id' => $eksportir->user_id,
                'eksportir_name' => $eksportir->name,
                'old_status' => $order->getOriginal('shipping_status'),
                'new_status' => $request->shipping_status,
                'reason' => $reason
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Status pengiriman berhasil diperbarui.',
                'new_status' => $request->shipping_status
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error updating shipping status', [
                'order_id' => $orderId,
                'eksportir_id' => $eksportir->user_id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memperbarui status.'
            ], 500);
        }
    }
    
    /**
     * Update payment status for eksportir's orders
     */
    public function updatePaymentStatus(Request $request, $orderId)
    {
        $request->validate([
            'payment_status' => 'required|string|in:pending,paid,failed,cancelled',
            'reason' => 'nullable|string|max:255'
        ]);

        $eksportir = Auth::user();
        
        // Verify eksportir has products in this order
        $productIds = Product::where('user_id', $eksportir->user_id)
                            ->pluck('product_id')
                            ->toArray();
        
        $order = CheckoutOrder::where('order_id', $orderId)->firstOrFail();
        
        // Verify order contains eksportir's products
        $hasEksportirProducts = false;
        if ($order->cart_items && is_array($order->cart_items)) {
            foreach ($order->cart_items as $item) {
                if (isset($item['product_id']) && in_array($item['product_id'], $productIds)) {
                    $hasEksportirProducts = true;
                    break;
                }
            }
        }
        
        if (!$hasEksportirProducts) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have products in this order.'
            ], 403);
        }

        try {
            $oldStatus = $order->status;
            $order->status = $request->payment_status;
            $order->save();
            
            Log::info('Payment status updated by eksportir', [
                'order_id' => $orderId,
                'eksportir_id' => $eksportir->user_id,
                'eksportir_name' => $eksportir->name,
                'old_status' => $oldStatus,
                'new_status' => $request->payment_status,
                'reason' => $request->reason ?: "Status updated by eksportir {$eksportir->name}"
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Status pembayaran berhasil diperbarui.',
                'new_status' => $request->payment_status
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error updating payment status', [
                'order_id' => $orderId,
                'eksportir_id' => $eksportir->user_id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memperbarui status pembayaran.'
            ], 500);
        }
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
