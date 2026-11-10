<?php

namespace App\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Livewire\Attributes\Lazy;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;

// Lazy widgets are loaded together in ONE bundled request instead of one request per chart
#[Lazy(isolate: false)]
class ProductStockChart extends ChartWidget
{
    protected static ?string $heading = 'Products by Stock Range';
    
    protected static ?int $sort = 5;

    // Half width
    protected int | string | array $columnSpan = 1;

    protected static bool $isLazy = true;
    protected static ?string $pollingInterval = '120s';
    protected static ?string $maxHeight = '300px';

    protected function getData(): array
    {
        return Cache::remember('admin_product_stock_chart', 300, function () {
            // Single aggregate query instead of 5 separate COUNT queries
            $counts = Product::query()
                ->selectRaw('SUM(CASE WHEN stock_quantity >= 0 AND stock_quantity <= 10 THEN 1 ELSE 0 END) as r0_10')
                ->selectRaw('SUM(CASE WHEN stock_quantity >= 11 AND stock_quantity <= 50 THEN 1 ELSE 0 END) as r11_50')
                ->selectRaw('SUM(CASE WHEN stock_quantity >= 51 AND stock_quantity <= 100 THEN 1 ELSE 0 END) as r51_100')
                ->selectRaw('SUM(CASE WHEN stock_quantity >= 101 AND stock_quantity <= 500 THEN 1 ELSE 0 END) as r101_500')
                ->selectRaw('SUM(CASE WHEN stock_quantity > 500 THEN 1 ELSE 0 END) as r500_plus')
                ->toBase()
                ->first();

            $stockRanges = [
                '0-10' => (int) ($counts->r0_10 ?? 0),
                '11-50' => (int) ($counts->r11_50 ?? 0),
                '51-100' => (int) ($counts->r51_100 ?? 0),
                '101-500' => (int) ($counts->r101_500 ?? 0),
                '500+' => (int) ($counts->r500_plus ?? 0),
            ];

            return [
                'datasets' => [
                    [
                        'label' => 'Products',
                        'data' => array_values($stockRanges),
                        'backgroundColor' => [
                            '#EF4444', '#F59E0B', '#3B82F6', '#10B981', '#8B5CF6'
                        ],
                        'borderColor' => [
                            '#DC2626', '#D97706', '#2563EB', '#059669', '#7C3AED'
                        ],
                        'borderWidth' => 1,
                        'borderRadius' => 6,
                    ],
                ],
                'labels' => array_keys($stockRanges),
            ];
        });
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'stepSize' => 5,
                    ],
                ],
            ],
        ];
    }
}
