<?php

namespace App\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Livewire\Attributes\Lazy;
use App\Models\CheckoutOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

// Lazy widgets are loaded together in ONE bundled request instead of one request per chart
#[Lazy(isolate: false)]
class ProductsByCategoryChart extends ChartWidget
{
    protected static ?string $heading = 'Products by Category';
    
    protected static ?int $sort = 3;

    // Half width — sits side by side with UserRoleDistribution
    protected int | string | array $columnSpan = 1;

    protected static bool $isLazy = true;
    protected static ?string $pollingInterval = '120s';
    protected static ?string $maxHeight = '300px';

    protected function getData(): array
    {
        return Cache::remember('admin_products_by_category', 300, function () {
            // Get most purchased products by category from checkout orders
            // Only fetch the cart_items column (instead of every column of orders + users)
            $orders = CheckoutOrder::join('users', 'checkout_orders.user_id', '=', 'users.user_id')
                ->where('checkout_orders.status', 'paid')
                ->where('users.role', 'impor')
                ->select('checkout_orders.cart_items')
                ->get();

            $normalizeItems = function ($cartItems) {
                if (is_string($cartItems)) {
                    return json_decode($cartItems, true) ?? [];
                }

                return is_array($cartItems) ? $cartItems : [];
            };

            // Collect every product id once, then load all categories in a single query
            // (previously one Product::find() query per cart item = N+1 queries)
            $productIds = $orders
                ->flatMap(fn ($order) => collect($normalizeItems($order->cart_items))->map(fn ($item) => $item['product_id'] ?? $item['id'] ?? null))
                ->filter(fn ($id) => $id !== null && $id !== '')
                ->unique()
                ->values();

            $productCategories = $productIds->isEmpty()
                ? collect()
                : \App\Models\Product::whereIn('product_id', $productIds)->pluck('category', 'product_id');

            $categoryData = $orders->flatMap(function ($order) use ($normalizeItems, $productCategories) {
                    return collect($normalizeItems($order->cart_items))->map(function ($item) use ($productCategories) {
                        $id = $item['product_id'] ?? $item['id'] ?? null;
                        $hasProduct = $id !== null && is_scalar($id) && $productCategories->has($id);
                        return [
                            'category' => $hasProduct ? $productCategories->get($id) : ($item['category'] ?? 'Unknown'),
                            'quantity' => $item['quantity'] ?? 1
                        ];
                    });
                })
                ->groupBy('category')
                ->map(function ($items, $category) {
                    return [
                        'category' => $category,
                        'total_quantity' => $items->sum('quantity')
                    ];
                })
                ->sortByDesc('total_quantity')
                ->take(8)
                ->values();

            // Fallback: get from products if no orders
            if ($categoryData->isEmpty()) {
                $categoryData = \App\Models\Product::select('category', DB::raw('count(*) as total_quantity'))
                    ->where('status', 'approved')
                    ->groupBy('category')
                    ->orderByDesc('total_quantity')
                    ->take(8)
                    ->get()
                    ->map(function ($item) {
                        return [
                            'category' => $item->category,
                            'total_quantity' => $item->total_quantity
                        ];
                    });
            }

            $labels = $categoryData->map(function ($item) {
                return $item['category'] . ' (' . $item['total_quantity'] . ')';
            })->toArray();

            return [
                'datasets' => [
                    [
                        'label' => 'Products',
                        'data' => $categoryData->pluck('total_quantity')->toArray(),
                        'backgroundColor' => [
                            '#3B82F6', '#10B981', '#F59E0B', '#EF4444', 
                            '#8B5CF6', '#EC4899', '#06B6D4', '#84CC16'
                        ],
                        'borderWidth' => 0,
                    ],
                ],
                'labels' => $labels,
            ];
        });
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getOptions(): \Filament\Support\RawJs
    {
        return \Filament\Support\RawJs::make(<<<'JS'
        {
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        padding: 15,
                        usePointStyle: true,
                    },
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.label || '';
                            if (label.includes('(')) {
                                label = label.substring(0, label.lastIndexOf('(')).trim();
                            }
                            let value = context.raw || 0;
                            return ' ' + label + ': ' + value;
                        }
                    }
                }
            },
            scales: {
                x: {
                    display: false,
                },
                y: {
                    display: false,
                },
            },
            cutout: '60%',
        }
        JS);
    }
}
