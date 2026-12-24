@extends('layouts.app')

@section('title', 'Payment successful')

@section('content')
    <x-card class="max-w-2xl mx-auto sm:p-10 text-center">
        <span class="inline-flex items-center justify-center w-16 h-16 rounded-full mb-6 bg-green-100 text-green-600"><svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg></span>
        <h1 class="text-3xl font-bold text-blue-800 mb-2">Payment successful</h1>
        <p class="text-gray-500 mb-8">Thank you for your order. The exporter has been notified and will prepare your shipment.</p>
        <dl class="text-left border-t border-b border-gray-200 py-4 mb-8">
            <x-row label="Order ID">{{ $order->order_id }}</x-row>
            <x-row label="Total">{{ $order->money($order->total_amount) }}</x-row>
            <x-row label="Status"><x-status :value="$order->status" /></x-row>
        </dl>
        <div class="flex flex-col sm:flex-row gap-3 justify-center">
            <a href="{{ route('transactions.show', $order->order_id) }}" class="px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold transition-colors">View Order</a>
            <a href="{{ route('invoice.show', $order->order_id) }}" class="px-6 py-3 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-lg font-semibold transition-colors">View Invoice</a>
            <a href="{{ route('catalog') }}" class="px-6 py-3 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-lg font-semibold transition-colors">Continue Shopping</a>
        </div>
    </x-card>
@endsection
