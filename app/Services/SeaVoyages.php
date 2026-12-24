<?php

namespace App\Services;

use App\Models\CheckoutOrder;
use App\Models\User;
use Illuminate\Support\Collection;

/** The voyages on the map of the home pages (website and app) */
class SeaVoyages
{
    private const EXAMPLES = [
        ['Netherlands', 'Indonesia'], ['Japan', 'Thailand'], ['Brazil', 'Vietnam'],
        ['Indonesia', 'United States'], ['Kenya', 'Malaysia'],
    ];

    /** Example routes for visitors and for users without a shipment at sea */
    public static function examples(): array
    {
        $routes = app(SeaRoute::class);

        return array_map(function ($pair) use ($routes) {
            $route = $routes->between(...$pair);
            $last = end($route['ports']);

            return $route + [
                'title' => "Example: {$pair[0]} to {$pair[1]}",
                'current' => count($route['ports']) - 1,
                'status' => "Arrived at {$last['name']}, {$last['country']}",
                'example' => true,
            ];
        }, self::EXAMPLES);
    }

    /** Shipments of this importer or exporter that are under way; examples when there are none */
    public static function for(User $user): array
    {
        $orders = CheckoutOrder::where('status', 'paid')
            ->whereIn('shipping_status', ['shipped', 'in_transit'])
            ->when($user->role === 'impor', fn ($q) => $q->where('user_id', $user->user_id))
            ->latest('updated_at')->limit($user->role === 'impor' ? 3 : 50)->get()
            ->when($user->role !== 'impor', fn (Collection $orders) => $orders->filter(fn ($order) => $order->itemsSoldBy($user) !== [])->take(3));

        return $orders->map->voyage()->filter()->values()->all() ?: self::examples();
    }
}
