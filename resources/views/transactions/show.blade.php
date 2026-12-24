@extends('layouts.app')

@section('title', 'Order ' . $order->order_id)

@section('content')
    <a href="{{ route('transactions.index') }}" class="text-blue-600 hover:underline text-sm">&larr; All transactions</a>
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 mt-3 mb-8">
        <div class="min-w-0">
            <h1 class="text-3xl font-bold text-blue-800">Order Detail</h1>
            <p class="text-gray-500 mt-1 break-all">{{ $order->order_id }} &middot; {{ $order->created_at->format('d M Y, H:i') }} WIB</p>
        </div>
        <div class="flex flex-wrap gap-3">
            @if ($order->status === 'paid')
                <a href="{{ route('transactions.tracking', $order->order_id) }}" class="px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold transition-colors">Track Shipment</a>
            @endif
            @if (in_array($order->status, ['paid', 'refunded']))
                <a href="{{ route('invoice.show', $order->order_id) }}" class="px-6 py-3 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-lg font-semibold transition-colors">View Invoice</a>
            @endif
            @include('transactions.partials.pay')
        </div>
    </div>

    @if ($order->status === 'pending')
        <p class="bg-yellow-100 text-yellow-800 rounded-lg px-4 py-3 mb-6">
            This order is waiting for your payment. Stock is only reserved once the payment has been received.
        </p>
    @elseif (in_array($order->status, ['failed', 'cancelled', 'expired']))
        <p class="bg-red-100 text-red-800 rounded-lg px-4 py-3 mb-6">
            This order was not paid and is closed. The products that are still in your <a href="{{ route('formimportir') }}" class="underline font-semibold">cart</a> can be ordered again.
        </p>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6">
            <x-card title="Products">
                @include('transactions.partials.items', ['items' => $order->displayItems()])
            </x-card>
            @if ($order->notes)
                <x-card title="Notes"><p class="text-blue-900 whitespace-pre-line">{{ $order->notes }}</p></x-card>
            @endif
        </div>

        <div class="space-y-6">
            <x-card title="Status">
                <dl class="text-sm">
                    <x-row label="Payment"><x-status :value="$order->status" /></x-row>
                    @if ($order->status === 'paid')
                        <x-row label="Shipping"><x-status shipping :order="$order" /></x-row>
                    @endif
                    <x-row label="Method">{{ ucwords(str_replace('_', ' ', $order->payment_details['payment_type'] ?? $order->payment_method ?? 'midtrans')) }}</x-row>
                    @if ($order->payment_completed_at)
                        <x-row label="Paid on">{{ $order->payment_completed_at->format('d M Y, H:i') }}</x-row>
                    @endif
                </dl>
            </x-card>
            <x-card title="Summary">@include('transactions.partials.totals')</x-card>
            <x-card title="Ship to">@include('transactions.partials.address')</x-card>
        </div>
    </div>
@endsection
