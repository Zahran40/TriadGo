<?php

namespace App\Http\Controllers;

use App\Models\CheckoutOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TransactionController extends Controller
{
    /**
     * Transactions of the logged-in importer
     */
    public function index(Request $request)
    {
        CheckoutOrder::refreshStalePayments(Auth::id());

        $orders = $this->filteredOrders($request)->paginate(10)->withQueryString();
        $statusCounts = CheckoutOrder::statusCountsFor(Auth::id());

        return view('transactions.index', compact('orders', 'statusCounts'));
    }

    /**
     * Orders of the current importer, filtered by ?status= and ?search=
     */
    public static function filteredOrders(Request $request)
    {
        return CheckoutOrder::where('user_id', Auth::id())
            ->when($request->filled('status') && $request->status !== 'all', fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('order_id', 'LIKE', "%{$request->search}%")
                ->orWhere('name', 'LIKE', "%{$request->search}%")))
            ->orderByDesc('created_at')->orderByDesc('id');
    }

    public function show($orderId)
    {
        $order = $this->findOwnOrder($orderId);
        $order->syncPaymentWithMidtrans();

        return view('transactions.show', compact('order'));
    }

    /**
     * Tracking page, only for paid orders
     */
    public function tracking($orderId)
    {
        $order = $this->findOwnOrder($orderId);

        if ($order->status !== 'paid') {
            return redirect()->route('transactions.show', $orderId)
                ->with('error', 'Tracking is available once the order has been paid.');
        }

        return view('transactions.tracking', compact('order'));
    }

    public function downloadInvoice($orderId)
    {
        return redirect()->route('invoice.show', $this->findOwnOrder($orderId)->order_id);
    }

    private function findOwnOrder(string $orderId): CheckoutOrder
    {
        return CheckoutOrder::where('order_id', $orderId)->where('user_id', Auth::id())->firstOrFail();
    }
}
