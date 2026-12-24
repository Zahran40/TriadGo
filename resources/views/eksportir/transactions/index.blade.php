@extends('layouts.app')

@section('title', 'Transactions')

@section('content')
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-blue-800">Manage Transactions</h1>
        <p class="text-gray-500 mt-2">Orders that contain your products. The payment status is updated automatically by Midtrans; you update the shipping status.</p>
    </div>

    @foreach ([
        ['payment_status', 'Payment', $paymentStatusCounts, ['all' => 'All', 'pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed', 'cancelled' => 'Cancelled']],
        ['shipping_status', 'Shipping', $shippingStatusCounts, ['all' => 'All', 'processing' => 'Processing', 'shipped' => 'Shipped', 'in_transit' => 'In Transit', 'delivered' => 'Delivered']],
    ] as [$key, $title, $counts, $statuses])
        <h2 class="text-lg font-semibold text-blue-800 mb-3">{{ $title }}</h2>
        <nav class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4 mb-6" aria-label="Filter by {{ strtolower($title) }} status">
            @foreach ($statuses as $status => $label)
                <x-filter-card :label="$label" :count="$counts[$status] ?? 0" :active="request($key, 'all') === $status"
                    :href="route('eksportir.transactions.index', array_filter([$key => $status === 'all' ? null : $status] + request()->only(['payment_status', 'shipping_status', 'search'])))" />
            @endforeach
        </nav>
    @endforeach

    <form method="GET" class="product rounded-lg shadow-sm p-4 mb-6 flex flex-col sm:flex-row gap-3">
        @foreach (['payment_status', 'shipping_status'] as $key)
            @if (request($key)) <input type="hidden" name="{{ $key }}" value="{{ request($key) }}"> @endif
        @endforeach
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search by order ID or customer name" aria-label="Search orders"
            class="flex-1 px-4 py-2 border border-gray-300 rounded-lg">
        <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">Search</button>
        @if (request()->hasAny(['search', 'shipping_status', 'payment_status']))
            <a href="{{ route('eksportir.transactions.index') }}" class="px-6 py-2 text-center bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition-colors">Reset</a>
        @endif
    </form>

    @if ($orders->isEmpty())
        <x-card class="text-center py-12">
            <p class="text-lg text-gray-500">
                {{ request()->hasAny(['search', 'shipping_status', 'payment_status']) ? 'No orders match this filter.' : 'Orders appear here after an importer buys one of your products.' }}
            </p>
        </x-card>
    @else
        <div class="product rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-gray-500 uppercase border-b border-gray-200">
                        @foreach (['Order', 'Customer', 'Your sales', 'Payment', 'Shipping', ''] as $heading)
                            <th scope="col" class="px-6 py-4 font-medium">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ($orders as $order)
                        @php
                            $sold = collect($order->cart_items)->whereIn('product_id', $eksportirProductIds)
                                ->sum(fn ($item) => ($item['price'] ?? 0) * ($item['quantity'] ?? 1));
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <a href="{{ route('eksportir.transactions.show', $order->order_id) }}" class="font-medium text-blue-900 hover:underline">{{ $order->order_id }}</a>
                                <div class="text-gray-500">{{ $order->created_at->format('d M Y') }}</div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-blue-900">{{ $order->name }}</div>
                                <div class="text-gray-500">{{ $order->country }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap font-medium text-blue-900">{{ $order->money($sold) }}</td>
                            <td class="px-6 py-4"><x-status :value="$order->status" /></td>
                            <td class="px-6 py-4">
                                @if ($order->status === 'paid') <x-status shipping :order="$order" /> @else <span class="text-gray-500">-</span> @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right space-x-3">
                                @include('eksportir.transactions.partials.next-step')
                                <a href="{{ route('eksportir.transactions.show', $order->order_id) }}" class="text-blue-600 hover:underline font-medium">Detail</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
@endsection
