<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Product;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Cart of the logged-in importer (used by the website and the mobile app)
 */
class CartController extends Controller
{
    public function __construct(private CheckoutService $checkout)
    {
    }

    public function index()
    {
        $items = $this->checkout->cartItems(Auth::user());

        return response()->json([
            'success' => true,
            'cart_items' => $items,
        ] + $this->summary());
    }

    public function add(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|integer|exists:products,product_id',
            'quantity' => 'required|integer|min:1',
        ]);

        $cartItem = DB::transaction(function () use ($data) {
            $product = Product::whereKey($data['product_id'])->lockForUpdate()->firstOrFail();
            $cartItem = Cart::firstOrNew(['user_id' => Auth::id(), 'product_id' => $product->product_id]);
            $quantity = (int) $cartItem->quantity + $data['quantity'];

            $this->checkout->assertPurchasable($product, $quantity);
            $cartItem->fill(['quantity' => $quantity, 'price' => $product->price])->save();

            return $cartItem;
        });

        return $this->success('Item added to cart successfully', ['cart_item' => $cartItem->load('product')]);
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate(['quantity' => 'required|integer|min:1']);
        $cartItem = $this->findItem($id);

        $this->checkout->assertPurchasable($cartItem->product, $data['quantity']);
        $cartItem->update(['quantity' => $data['quantity'], 'price' => $cartItem->product->price]);

        return $this->success('Cart updated successfully', ['cart_item' => $cartItem]);
    }

    public function remove($id)
    {
        $this->findItem($id)->delete();

        return $this->success('Item removed from cart');
    }

    public function clear()
    {
        Cart::where('user_id', Auth::id())->delete();

        return $this->success('Cart cleared successfully');
    }

    public function count()
    {
        return response()->json(['success' => true, 'count' => (int) Auth::user()->getCartCount()]);
    }

    private function findItem($id): Cart
    {
        $item = Cart::with('product')->where('user_id', Auth::id())->find($id);
        abort_if(!$item, 404, 'Cart item not found');

        return $item;
    }

    private function success(string $message, array $extra = []): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message] + $extra + $this->summary());
    }

    private function summary(): array
    {
        $items = $this->checkout->cartItems(Auth::user());
        $totals = $this->checkout->totals($items);

        return [
            'cart_count' => (int) $items->sum('quantity'),
            'cart_total' => $totals['subtotal'],
            'totals' => $totals,
        ];
    }
}
