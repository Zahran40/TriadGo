@extends('layouts.app')

@section('title', 'Track ' . $order->order_id)

@php
    // Dates come from the real status history; steps that have not happened yet have no date
    $dates = collect($order->payment_details['shipping_changes'] ?? [])
        ->mapWithKeys(fn ($change) => [$change['new_shipping_status'] => \Carbon\Carbon::parse($change['shipping_status_changed_at'])->timezone(config('app.timezone'))]);
    $steps = [
        'pending' => ['Payment received', 'Your payment has been confirmed.', $order->payment_completed_at],
        'processing' => ['Processing', 'The exporter is preparing and packing your order.', $dates['processing'] ?? null],
        'shipped' => ['Shipped', 'The package has been handed over to the carrier.', $dates['shipped'] ?? null],
        'in_transit' => ['In transit', 'The package is on its way to the destination country.', $dates['in_transit'] ?? null],
        'delivered' => ['Delivered', 'The package has arrived.', $dates['delivered'] ?? null],
    ];
    $voyage = $order->voyage();
    $current = array_search($order->shipping_status, array_keys($steps));
@endphp

@section('content')
    <a href="{{ route('transactions.show', $order->order_id) }}" class="text-blue-600 hover:underline text-sm">&larr; Order detail</a>
    <div class="mt-3 mb-8">
        <h1 class="text-3xl font-bold text-blue-800">Track Shipment</h1>
        <p class="text-gray-500 mt-1 break-all">{{ $order->order_id }}</p>
    </div>

    @if ($voyage)
        <x-card class="mb-6">
            <x-ship-map :voyages="[$voyage]" />
        </x-card>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <x-card title="{{ $voyage ? 'Ports on the route' : 'Shipment status' }}" class="lg:col-span-2">
            @if ($voyage)
                @include('transactions.partials.voyage')
                <p class="text-sm text-gray-500 mt-6">The position is the last port reported by the exporter, not a live GPS signal.</p>
            @elseif ($order->shipping_status === 'returned')
                <p class="bg-yellow-100 text-yellow-800 rounded-lg px-4 py-3">This shipment was returned to the exporter.</p>
            @else
                <ol class="tracking-steps">
                    @foreach (array_values($steps) as $index => [$title, $text, $date])
                        <li class="{{ $index < $current || $order->shipping_status === 'delivered' ? 'done' : ($index === $current ? 'now' : '') }}"
                            @if ($index === $current) aria-current="step" @endif>
                            <h3 class="font-semibold">{{ $title }}</h3>
                            <p class="text-sm">{{ $text }}</p>
                            @if ($date && $index <= $current)
                                <time class="text-sm">{{ $date->format('d M Y, H:i') }} WIB</time>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-card>

        <div class="space-y-6">
            <x-card title="Destination">@include('transactions.partials.address')</x-card>
            <x-card title="Products">@include('transactions.partials.items', ['items' => $order->displayItems()])</x-card>
        </div>
    </div>
@endsection
