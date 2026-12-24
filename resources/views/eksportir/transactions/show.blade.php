@extends('layouts.app')

@section('title', 'Order ' . $order->order_id)

@php
    $steps = ['processing' => 'Processing', 'shipped' => 'Shipped', 'in_transit' => 'In Transit', 'delivered' => 'Delivered'];
    $current = array_search($order->shipping_status, array_keys($steps));
    $voyage = $order->voyage();
    $items = $order->displayItems($eksportirItems);
@endphp

@section('content')
    <a href="{{ route('eksportir.transactions.index') }}" class="text-blue-600 hover:underline text-sm">&larr; All transactions</a>
    <div class="mt-3 mb-8">
        <h1 class="text-3xl font-bold text-blue-800">Order Detail</h1>
        <p class="text-gray-500 mt-1 break-all">{{ $order->order_id }} &middot; {{ $order->created_at->format('d M Y, H:i') }} WIB</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6">
            <x-card title="Shipping">
                @if ($order->status !== 'paid')
                    <p class="text-gray-500">
                        {{ $order->status === 'pending' ? 'Waiting for the importer to pay. You can ship the order as soon as the payment has been received.' : 'This order was not paid, so there is nothing to ship.' }}
                    </p>
                @elseif ($order->shipping_status === 'returned')
                    <p class="text-gray-500">This shipment was returned.</p>
                @else
                    @if ($voyage)
                        <x-ship-map :voyages="[$voyage]" class="mb-6" />
                    @else
                        <ol class="grid grid-cols-4 gap-2 mb-6 text-center text-xs sm:text-sm">
                            @foreach ($steps as $status => $label)
                                @php $reached = $current !== false && $loop->index <= $current; @endphp
                                <li @if ($loop->index === $current) aria-current="step" @endif>
                                    <span class="block h-2 rounded-full mb-2 {{ $reached ? 'bg-blue-600' : 'bg-gray-200' }}"></span>
                                    <span class="{{ $reached ? 'font-semibold text-blue-900' : 'text-gray-500' }}">{{ $label }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                    @include('eksportir.transactions.partials.next-step', ['class' => 'w-full sm:w-auto px-6 py-3'])
                    @if ($order->shipping_status === 'delivered')
                        <p class="text-gray-500">The order has been delivered.</p>
                    @endif
                @endif
            </x-card>
            <x-card title="Your products in this order">
                @include('transactions.partials.items')
            </x-card>
            @if ($order->notes)
                <x-card title="Notes from the importer"><p class="text-blue-900 whitespace-pre-line">{{ $order->notes }}</p></x-card>
            @endif
        </div>

        <div class="space-y-6">
            <x-card title="Summary">
                <dl class="text-sm">
                    <x-row label="Payment"><x-status :value="$order->status" /></x-row>
                    @if ($order->payment_completed_at)
                        <x-row label="Paid on">{{ $order->payment_completed_at->format('d M Y, H:i') }}</x-row>
                    @endif
                    <x-row label="Your sales" class="border-t border-gray-200 mt-2 pt-3 text-lg font-bold">{{ $order->money(array_sum(array_column($items, 'total'))) }}</x-row>
                </dl>
            </x-card>
            @if ($voyage)
                <x-card title="Ports on the route">@include('transactions.partials.voyage')</x-card>
            @endif
            <x-card title="Ship to">@include('transactions.partials.address')</x-card>
        </div>
    </div>
@endsection
