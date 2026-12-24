@extends('layouts.app')

@section('title', 'Transactions')

@section('content')
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-blue-800">Transactions</h1>
        <p class="text-gray-500 mt-2">All your orders and their payment and shipping status.</p>
    </div>

    <nav class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 mb-8" aria-label="Filter by status">
        @foreach (['all' => 'All', 'pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'expired' => 'Expired'] as $status => $label)
            <x-filter-card :label="$label" :count="$statusCounts[$status] ?? 0" :active="request('status', 'all') === $status"
                :href="route('transactions.index', array_filter(['status' => $status === 'all' ? null : $status, 'search' => request('search')]))" />
        @endforeach
    </nav>

    <form method="GET" class="product rounded-lg shadow-sm p-4 mb-6 flex flex-col sm:flex-row gap-3">
        @if (request('status'))
            <input type="hidden" name="status" value="{{ request('status') }}">
        @endif
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search by order ID or name" aria-label="Search orders"
            class="flex-1 px-4 py-2 border border-gray-300 rounded-lg">
        <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">Search</button>
        @if (request()->hasAny(['search', 'status']))
            <a href="{{ route('transactions.index') }}" class="px-6 py-2 text-center bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition-colors">Reset</a>
        @endif
    </form>

    @if ($orders->isEmpty())
        <x-card class="text-center py-12">
            <p class="text-lg text-gray-500 mb-6">
                {{ request()->hasAny(['search', 'status']) ? 'No orders match this filter.' : 'You have no orders yet.' }}
            </p>
            <a href="{{ route('catalog') }}" class="inline-block px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">Start Shopping</a>
        </x-card>
    @else
        <div class="product rounded-lg shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-gray-500 uppercase border-b border-gray-200">
                        @foreach (['Order', 'Date', 'Total', 'Payment', 'Shipping', ''] as $heading)
                            <th scope="col" class="px-6 py-4 font-medium">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ($orders as $order)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <a href="{{ route('transactions.show', $order->order_id) }}" class="font-medium text-blue-900 hover:underline">{{ $order->order_id }}</a>
                                <div class="text-gray-500">{{ count($order->cart_items ?? []) }} product(s)</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-blue-900">{{ $order->created_at->format('d M Y, H:i') }}</td>
                            <td class="px-6 py-4 whitespace-nowrap font-medium text-blue-900">{{ $order->money($order->total_amount) }}</td>
                            <td class="px-6 py-4"><x-status :value="$order->status" /></td>
                            <td class="px-6 py-4">
                                @if ($order->status === 'paid') <x-status shipping :order="$order" /> @else <span class="text-gray-500">-</span> @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right space-x-4 font-medium">
                                @if ($order->status === 'pending')
                                    <a href="{{ route('transactions.show', $order->order_id) }}" class="text-orange-600 hover:underline">Pay</a>
                                @elseif ($order->status === 'paid')
                                    <a href="{{ route('transactions.tracking', $order->order_id) }}" class="text-blue-600 hover:underline">Track</a>
                                    <a href="{{ route('invoice.show', $order->order_id) }}" class="text-blue-600 hover:underline">Invoice</a>
                                @endif
                                <a href="{{ route('transactions.show', $order->order_id) }}" class="text-blue-600 hover:underline">Detail</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
@endsection
