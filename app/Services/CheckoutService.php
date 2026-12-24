<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CheckoutOrder;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Single source of truth for cart pricing and order creation (used by the website and the mobile API).
 * Prices, tax, shipping and currency are ALWAYS calculated here, never taken from the client.
 */
class CheckoutService
{
    public const CURRENCY = 'USD';
    public const SHIPPING_COST = 25.00;
    public const TAX_RATE = 0.10;

    /**
     * Cart items with their product, after syncing the stored price with the current product price.
     */
    public function cartItems(User $user): Collection
    {
        return $user->getCartWithProducts()
            ->filter(fn (Cart $item) => $item->product !== null)
            ->each(function (Cart $item) {
                if ((float) $item->price !== (float) $item->product->price) {
                    $item->update(['price' => $item->product->price]);
                }
            })
            ->values();
    }

    public function totals(Collection $items): array
    {
        $subtotal = round($items->sum(fn (Cart $item) => (float) $item->price * $item->quantity), 2);
        $shipping = $items->isEmpty() ? 0.0 : self::SHIPPING_COST;
        $tax = round($subtotal * self::TAX_RATE, 2);

        return [
            'subtotal' => $subtotal,
            'shipping_cost' => $shipping,
            'tax_amount' => $tax,
            'total_amount' => round($subtotal + $shipping + $tax, 2),
            'currency' => self::CURRENCY,
        ];
    }

    /**
     * Throws a validation error when this product/quantity cannot be bought right now.
     */
    public function assertPurchasable(Product $product, int $quantity): void
    {
        if ($product->status !== 'approved') {
            throw ValidationException::withMessages([
                'product_id' => "{$product->product_name} is no longer available.",
            ]);
        }

        if ($quantity > $product->stock_quantity) {
            throw ValidationException::withMessages([
                'quantity' => "Insufficient stock for {$product->product_name}. Available: {$product->stock_quantity}",
            ]);
        }
    }

    /**
     * Create an unpaid order from the user's cart.
     * Pressing "pay" again for an unchanged cart reuses the unpaid order instead of creating a duplicate.
     *
     * @param  array  $billing  name, email, phone, address, city, state, zip_code, country, notes
     */
    public function createOrder(User $user, array $billing): CheckoutOrder
    {
        $items = $this->cartItems($user);

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['cart' => 'Cart is empty']);
        }

        $items->each(fn (Cart $item) => $this->assertPurchasable($item->product, $item->quantity));

        $lines = $items->map(fn (Cart $item) => [
            'product_id' => $item->product_id,
            'product_name' => $item->product->product_name,
            'product_sku' => $item->product->product_sku,
            'product_image' => $item->product->product_image,
            'quantity' => $item->quantity,
            'price' => $item->price,
            'total' => round((float) $item->price * $item->quantity, 2),
            'weight' => $item->product->weight,
            'country_of_origin' => $item->product->country_of_origin,
        ])->all();

        $billing = array_intersect_key($billing, array_flip([
            'name', 'email', 'phone', 'address', 'city', 'state', 'zip_code', 'country', 'notes',
        ]));

        if ($existing = $this->reusableOrder($user, $lines)) {
            $existing->update($billing);

            return $existing;
        }

        // The payment itself starts on the payment page, when the customer has chosen a method
        return CheckoutOrder::create($billing + $this->totals($items) + [
            'user_id' => $user->user_id,
            'order_id' => CheckoutOrder::generateOrderId(),
            'status' => 'pending',
            'payment_method' => 'midtrans',
            'cart_items' => $lines,
            'discount_amount' => 0,
        ]);
    }

    private function reusableOrder(User $user, array $lines): ?CheckoutOrder
    {
        $signature = fn (array $items) => collect($items)
            ->map(fn ($i) => $i['product_id'] . 'x' . $i['quantity'] . '@' . number_format((float) $i['price'], 2, '.', ''))
            ->sort()->implode('|');

        return CheckoutOrder::where('user_id', $user->user_id)
            ->where('status', 'pending')
            // keep a margin so the customer still has time to pay
            ->where('created_at', '>', now()->subMinutes(CheckoutOrder::PAYMENT_WINDOW_MINUTES - 15))
            ->latest('id')
            ->get()
            ->first(fn (CheckoutOrder $order) => $signature($order->cart_items ?? []) === $signature($lines));
    }
}
