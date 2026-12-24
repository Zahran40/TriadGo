<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CheckoutOrder;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Daily admin work on the phone: overview, product approval, orders and users.
 * Everything else (editing records, exports) stays in the Filament panel.
 */
class AdminController extends Controller
{
    public function dashboard()
    {
        return response()->json([
            'users' => User::selectRaw('role, COUNT(*) as total')->groupBy('role')->pluck('total', 'role'),
            'products' => Product::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'orders' => CheckoutOrder::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'revenue' => (float) CheckoutOrder::where('status', 'paid')->where('currency', 'USD')->sum('total_amount'),
        ]);
    }

    public function products(Request $request)
    {
        $request->validate(['status' => 'nullable|in:pending,approved,rejected,archived']);

        return response()->json(Present::page(
            Product::with('user')
                ->when($request->status, fn ($q, $status) => $q->where('status', $status))
                ->when($request->search, fn ($q, $search) => $q->where('product_name', 'LIKE', "%{$search}%"))
                ->latest('product_id')->paginate(15),
            Present::product(...)
        ));
    }

    public function review(Request $request, $id)
    {
        $data = $request->validate(['status' => 'required|in:approved,rejected']);
        $product = Product::with('user')->findOrFail($id);
        $product->update($data); // the model notifies the exporter

        return response()->json(['success' => true, 'product' => Present::product($product)]);
    }

    public function orders(Request $request)
    {
        return response()->json(Present::page(
            CheckoutOrder::query()
                ->when($request->filled('status') && $request->status !== 'all', fn ($q) => $q->where('status', $request->status))
                ->when($request->search, fn ($q, $search) => $q->where(fn ($q) => $q
                    ->where('order_id', 'LIKE', "%{$search}%")->orWhere('name', 'LIKE', "%{$search}%")))
                ->latest('id')->paginate(15),
            fn ($order) => Present::order($order)
        ));
    }

    public function order($orderId)
    {
        return response()->json([
            'order' => Present::order(CheckoutOrder::where('order_id', $orderId)->firstOrFail(), detail: true),
        ]);
    }

    public function users(Request $request)
    {
        return response()->json(Present::page(
            User::query()
                ->when($request->role, fn ($q, $role) => $q->where('role', $role))
                ->when($request->search, fn ($q, $search) => $q->where(fn ($q) => $q
                    ->where('name', 'LIKE', "%{$search}%")->orWhere('email', 'LIKE', "%{$search}%")))
                ->latest('user_id')->paginate(20),
            Present::me(...)
        ));
    }
}
