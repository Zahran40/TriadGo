<?php

namespace App\Http\Controllers\Api;

use App\Models\CheckoutOrder;
use App\Models\Comment;
use App\Models\Product;
use App\Models\ProductRequest;
use App\Models\User;
use Carbon\Carbon;

/**
 * What the mobile app receives. Lists every field on purpose, so private data
 * (e-mail, phone, payment details) is never sent just because a column exists.
 */
class Present
{
    public static function me(User $user): array
    {
        return self::user($user) + ['email' => $user->email, 'phone' => $user->phone];
    }

    public static function user($user): ?array
    {
        return $user ? [
            'id' => $user->user_id,
            'name' => $user->name,
            'role' => $user->role ?? null,
            'country' => $user->country,
            'avatar_url' => $user->avatar_url ?? asset('images/default-avatar.svg'),
        ] : null;
    }

    public static function product(Product $product): array
    {
        return [
            'id' => $product->product_id,
            'name' => $product->product_name,
            'description' => $product->product_description,
            'category' => $product->category,
            'price' => (float) $product->price,
            'stock' => (int) $product->stock_quantity,
            'sku' => $product->product_sku,
            'weight' => (float) $product->weight,
            'origin' => $product->country_of_origin,
            'status' => $product->status,
            'image_url' => $product->image_url,
            'seller' => $product->relationLoaded('user') ? self::user($product->user) : null,
            'created_at' => $product->created_at?->toIso8601String(),
        ];
    }

    public static function comment(Comment $comment): array
    {
        return [
            'id' => $comment->comment_id,
            'text' => $comment->comment_text,
            'rating' => (int) $comment->rating,
            'user' => self::user($comment->user),
            'product' => $comment->relationLoaded('product') && $comment->product
                ? ['id' => $comment->product->product_id, 'name' => $comment->product->product_name]
                : null,
            'created_at' => $comment->created_at?->toIso8601String(),
        ];
    }

    public static function request(ProductRequest $request): array
    {
        return [
            'id' => $request->id,
            'text' => $request->request_text,
            'status' => $request->status,
            'importer' => $request->relationLoaded('importir') ? self::user($request->importir) : null,
            'exporter' => $request->relationLoaded('eksportir') ? self::user($request->eksportir) : null,
            // The importer can only open the product once it has been approved
            'product' => $request->relationLoaded('product') && $request->product
                ? ['id' => $request->product->product_id, 'name' => $request->product->product_name, 'status' => $request->product->status]
                : null,
            'created_at' => $request->created_at?->toIso8601String(),
        ];
    }

    /** With contact details: for the exporter who accepted it, like on the website */
    public static function acceptedRequest(ProductRequest $request): array
    {
        return ['importer' => $request->importir ? self::me($request->importir) : null] + self::request($request);
    }

    /**
     * @param  array|null  $items  only these order lines (what one exporter sold)
     */
    public static function order(CheckoutOrder $order, ?array $items = null, bool $detail = false): array
    {
        $lines = $order->displayItems($items);

        $data = [
            'order_id' => $order->order_id,
            'status' => $order->status,
            'shipping_status' => $order->shipping_status,
            'shipping_label' => $order->shipping_label,
            'currency' => $order->currency,
            'total' => (float) $order->total_amount,
            'items_total' => round(array_sum(array_column($lines, 'total')), 2),
            'customer' => $order->name,
            'items' => $lines,
            'created_at' => $order->created_at?->toIso8601String(),
        ];

        if (!$detail) {
            return $data;
        }

        return $data + [
            'invoice_code' => $order->invoice_code,
            'subtotal' => (float) $order->subtotal,
            'shipping_cost' => (float) $order->shipping_cost,
            'tax' => (float) $order->tax_amount,
            'payment_type' => $order->payment_details['payment_type'] ?? null,
            'paid_at' => $order->payment_completed_at?->toIso8601String(),
            'notes' => $order->notes,
            'voyage' => $order->voyage(),
            'address' => array_intersect_key(
                $order->getAttributes(),
                array_flip(['name', 'email', 'phone', 'address', 'city', 'state', 'zip_code', 'country'])
            ),
            'shipping_dates' => collect($order->payment_details['shipping_changes'] ?? [])
                ->mapWithKeys(fn ($change) => [
                    $change['new_shipping_status'] => Carbon::parse($change['shipping_status_changed_at'])->toIso8601String(),
                ])->all() ?: null,
        ];
    }

    public static function page($paginator, callable $item): array
    {
        return [
            'data' => collect($paginator->items())->map($item)->values(),
            'page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
        ];
    }
}
