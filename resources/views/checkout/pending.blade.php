@extends('layouts.app')

@section('title', 'Payment pending')

@section('content')
    <x-card class="max-w-2xl mx-auto sm:p-10 text-center">
        <span class="inline-flex items-center justify-center w-16 h-16 rounded-full mb-6 bg-yellow-100 text-yellow-600"><svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></span>
        <h1 class="text-3xl font-bold text-blue-800 mb-2">Waiting for your payment</h1>
        <p class="text-gray-500 mb-8">Finish the payment with the method you chose. This page updates by itself once the payment has been received.</p>
        <dl class="text-left border-t border-b border-gray-200 py-4 mb-8">
            <x-row label="Order ID">{{ $order->order_id }}</x-row>
            <x-row label="Total">{{ $order->money($order->total_amount) }}</x-row>
            <x-row label="Status"><x-status :value="$order->status" /></x-row>
        </dl>
        <div class="flex flex-col sm:flex-row gap-3 justify-center">
            @include('transactions.partials.pay')
            <a href="{{ route('transactions.show', $order->order_id) }}" class="px-6 py-3 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-lg font-semibold transition-colors">View Order</a>
        </div>
    </x-card>
@endsection

@push('scripts')
    <script>
        // Ask our server every 10 seconds, without disturbing the user, and move on when something changed
        setInterval(() => {
            if (document.hidden) return;
            site.get(@js(route('checkout.status', $order->order_id))).then(({ payment_status }) => {
                if (payment_status !== 'pending') {
                    location.href = payment_status === 'paid' ? @js(route('checkout.success', $order->order_id)) : @js(route('checkout.error', $order->order_id));
                }
            }).catch(() => {});
        }, 10000);
    </script>
@endpush
