<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use App\Models\CheckoutOrder;
use Filament\Tables\Actions\Action;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Js;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderMonitoring extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static string $view = 'filament.pages.order-monitoring';

    protected static ?string $navigationLabel = 'Order Monitoring';

    protected static ?string $title = 'Order Monitoring';

    protected static ?int $navigationSort = 3;

    /**
     * All header statistics computed with ONE aggregate query
     * (previously 9 separate queries executed inside the Blade view on every render/poll).
     */
    protected function getViewData(): array
    {
        $today = today()->toDateString();
        $weekStart = now()->startOfWeek();
        $weekEnd = now()->endOfWeek();
        $monthStart = now()->startOfMonth();

        $row = CheckoutOrder::query()
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders")
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_orders")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_orders")
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN total_amount ELSE 0 END) as paid_revenue")
            ->selectRaw('SUM(CASE WHEN DATE(created_at) = ? THEN 1 ELSE 0 END) as today_orders', [$today])
            ->selectRaw('SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as week_orders', [$weekStart, $weekEnd])
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as month_orders', [$monthStart])
            ->toBase()
            ->first();

        return [
            'orderStats' => [
                'total' => (int) ($row->total_orders ?? 0),
                'pending' => (int) ($row->pending_orders ?? 0),
                'paid' => (int) ($row->paid_orders ?? 0),
                'failed' => (int) ($row->failed_orders ?? 0),
                'revenue' => (float) ($row->paid_revenue ?? 0),
                'today' => (int) ($row->today_orders ?? 0),
                'week' => (int) ($row->week_orders ?? 0),
                'month' => (int) ($row->month_orders ?? 0),
            ],
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(CheckoutOrder::query())
            ->columns([
                Tables\Columns\TextColumn::make('order_id')
                    ->label('Order ID')
                    ->sortable()
                    ->searchable()
                    ->copyable()
                    ->copyMessage('Order ID copied to clipboard')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('name')
                    ->label('Customer')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->copyable()
                    ->icon('heroicon-m-envelope'),

                Tables\Columns\TextColumn::make('phone')
                    ->label('Phone')
                    ->searchable()
                    ->copyable()
                    ->icon('heroicon-m-phone'),

                Tables\Columns\TextColumn::make('country')
                    ->label('Country')
                    ->searchable()
                    ->badge()
                    ->icon('heroicon-m-map-pin'),

                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total Amount')
                    ->money('USD')
                    ->sortable()                ->weight('bold')
                ->color('success'),

            Tables\Columns\TextColumn::make('status')
                ->label('Status')
                ->badge()
                ->color(fn (string $state): string => match ($state) {
                    'pending' => 'warning',
                    'paid' => 'success',
                    'failed' => 'danger',
                    'cancelled' => 'gray',
                    default => 'gray',
                })
                    ->icons([
                        'heroicon-m-clock' => 'pending',
                        'heroicon-m-check-circle' => 'paid',
                        'heroicon-m-x-circle' => 'failed',
                        'heroicon-m-minus-circle' => 'cancelled',
                    ]),

                Tables\Columns\TextColumn::make('payment_method')
                    ->label('Payment Method')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn (string $state): string => strtoupper($state)),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Order Date')
                    ->dateTime('M d, Y H:i')
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('payment_completed_at')
                    ->label('Payment Date')
                    ->dateTime('M d, Y H:i')
                    ->sortable()
                    ->toggleable()
                    ->placeholder('Not paid yet'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Order Status')
                    ->options([
                        'pending' => 'Pending',
                        'paid' => 'Paid',
                        'failed' => 'Failed',
                        'cancelled' => 'Cancelled',
                        'expired' => 'Expired',
                        'refunded' => 'Refunded',
                    ]),

                Tables\Filters\Filter::make('created_at')
                    ->form([
                        \Filament\Forms\Components\DatePicker::make('created_from')
                            ->label('Order Date From'),
                        \Filament\Forms\Components\DatePicker::make('created_until')
                            ->label('Order Date Until'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['created_from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            )
                            ->when(
                                $data['created_until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($data['created_from'] ?? null) {
                            $indicators['created_from'] = 'Order from ' . \Carbon\Carbon::parse($data['created_from'])->toFormattedDateString();
                        }
                        if ($data['created_until'] ?? null) {
                            $indicators['created_until'] = 'Order until ' . \Carbon\Carbon::parse($data['created_until'])->toFormattedDateString();
                        }
                        return $indicators;
                    }),

                Tables\Filters\Filter::make('total_amount')
                    ->form([
                        \Filament\Forms\Components\TextInput::make('amount_from')
                            ->label('Amount From ($)')
                            ->numeric(),
                        \Filament\Forms\Components\TextInput::make('amount_until')
                            ->label('Amount Until ($)')
                            ->numeric(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['amount_from'],
                                fn (Builder $query, $amount): Builder => $query->where('total_amount', '>=', $amount),
                            )
                            ->when(
                                $data['amount_until'],
                                fn (Builder $query, $amount): Builder => $query->where('total_amount', '<=', $amount),
                            );
                    }),
            ])            ->actions([
                Action::make('view_invoice')
                    ->label('Invoice')
                    ->icon('heroicon-m-document-text')
                    ->color('success')
                    ->url(fn (CheckoutOrder $record): string => route('invoice.show', $record->order_id))
                    ->openUrlInNewTab(),

                Action::make('view_details')
                    ->label('View Details')
                    ->icon('heroicon-m-eye')
                    ->color('info')
                    ->modalHeading(fn (CheckoutOrder $record): string => "Order Details: {$record->order_id}")
                    ->modalContent(fn (CheckoutOrder $record): \Illuminate\Contracts\View\View => view(
                        'filament.modals.order-details',
                        ['order' => $record]
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Action::make('view_items')
                    ->label('Items')
                    ->icon('heroicon-m-list-bullet')
                    ->color('warning')
                    ->modalHeading(fn (CheckoutOrder $record): string => "Order Items: {$record->order_id}")
                    ->modalContent(fn (CheckoutOrder $record): \Illuminate\Contracts\View\View => view(
                        'filament.modals.order-items',
                        ['order' => $record]
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Action::make('copy_order_id')
                    ->label('Copy ID')
                    ->icon('heroicon-m-clipboard')
                    ->color('gray')
                    ->alpineClickHandler(fn (CheckoutOrder $record): string =>
                        'window.navigator.clipboard?.writeText(' . Js::from($record->order_id) . '); $tooltip(\'Copied\', { theme: $store.theme })'),
            ])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->paginated([10, 25, 50, 100])
            ->poll('60s') // Auto refresh every 60 seconds
            ->emptyStateHeading('No orders found')
            ->emptyStateDescription('Orders from importers will appear here when they make purchases.')
            ->emptyStateIcon('heroicon-o-shopping-cart');
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('refresh')
                ->label('Refresh')
                ->icon('heroicon-m-arrow-path')
                ->action(fn () => $this->dispatch('$refresh')),
                
            \Filament\Actions\Action::make('export')
                ->label('Export Orders')
                ->icon('heroicon-m-arrow-down-tray')
                ->color('success')
                ->action(fn () => $this->exportCsv()),
        ];
    }

    /**
     * Download the orders that match the current table filters and search
     */
    private function exportCsv(): StreamedResponse
    {
        $orders = $this->getFilteredTableQuery()->orderByDesc('created_at')->get();

        return response()->streamDownload(function () use ($orders) {
            // Excel treats text starting with = + - @ as a formula: neutralise customer input
            $safe = fn ($value) => preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'" . $value : $value;
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF"); // UTF-8 marker for Excel
            fputcsv($file, ['Order ID', 'Date', 'Customer', 'Email', 'Phone', 'Country', 'Items', 'Total', 'Currency', 'Payment', 'Shipping', 'Paid at']);

            foreach ($orders as $order) {
                fputcsv($file, array_map($safe, [
                    $order->order_id, $order->created_at, $order->name, $order->email, $order->phone, $order->country,
                    collect($order->cart_items)->map(fn ($item) => ($item['product_name'] ?? $item['name'] ?? 'Product') . ' x' . ($item['quantity'] ?? 1))->implode('; '),
                    $order->total_amount, $order->currency, $order->status, $order->shipping_status, $order->payment_completed_at,
                ]));
            }
            fclose($file);
        }, 'triadgo-orders-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }
}
