@extends('layouts.app')

@section('title', 'Invoice ' . ($order->invoice_code ?? $order->order_id))

@section('content')
    <div class="invoice-actions max-w-4xl mx-auto flex flex-wrap justify-between items-center gap-3 mb-6">
        <a href="{{ url()->previous() === url()->current() ? url('/') : url()->previous() }}" class="text-blue-600 hover:underline text-sm">&larr; Back</a>
        <button type="button" onclick="window.print()" class="px-6 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold transition-colors">Print / Save as PDF</button>
    </div>

    <article class="invoice product max-w-4xl mx-auto rounded-lg shadow-sm p-6 sm:p-10">
        <div class="flex flex-col sm:flex-row justify-between gap-6 pb-8 border-b border-gray-200">
            <div class="flex items-center">
                <img src="{{ asset('tglogo.png') }}" alt="" class="site-logo mr-2">
                <span class="text-2xl font-bold gradient-move">Triad</span><span class="text-2xl font-bold gradient-move">Go</span>
            </div>
            <div class="sm:text-right">
                <h1 class="text-3xl font-bold text-blue-800">Invoice</h1>
                <p class="text-gray-500 break-all">{{ $order->invoice_code ?? $order->order_id }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-8 py-8">
            <section>
                <h2 class="text-sm font-semibold text-gray-500 mb-2">Billed to</h2>
                @include('transactions.partials.address')
            </section>
            <dl class="text-sm">
                <x-row label="Order ID">{{ $order->order_id }}</x-row>
                <x-row label="Order date">{{ $order->created_at->format('d M Y') }}</x-row>
                @if ($order->payment_completed_at)
                    <x-row label="Paid on">{{ $order->payment_completed_at->format('d M Y') }}</x-row>
                @endif
                <x-row label="Payment method">{{ ucwords(str_replace('_', ' ', $order->payment_details['payment_type'] ?? $order->payment_method ?? 'midtrans')) }}</x-row>
                <x-row label="Status"><x-status :value="$order->status" /></x-row>
            </dl>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-gray-500 uppercase border-b border-gray-200">
                        <th scope="col" class="py-3 pr-4 font-medium">Product</th>
                        <th scope="col" class="py-3 px-4 font-medium text-right">Price</th>
                        <th scope="col" class="py-3 px-4 font-medium text-right">Qty</th>
                        <th scope="col" class="py-3 pl-4 font-medium text-right">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 text-blue-900">
                    @foreach ($order->displayItems() as $item)
                        <tr>
                            <td class="py-4 pr-4">
                                <strong>{{ $item['name'] }}</strong>
                                @if ($item['sku']) <div class="text-gray-500">{{ $item['sku'] }}</div> @endif
                            </td>
                            <td class="py-4 px-4 text-right whitespace-nowrap">{{ $order->money($item['price']) }}</td>
                            <td class="py-4 px-4 text-right">{{ $item['quantity'] }}</td>
                            <td class="py-4 pl-4 text-right whitespace-nowrap font-medium">{{ $order->money($item['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="flex justify-end border-t border-gray-200 pt-6">
            <div class="w-full sm:w-80">@include('transactions.partials.totals')</div>
        </div>

        <footer class="mt-10 pt-6 border-t border-gray-200 text-sm text-gray-500">
            <p class="font-semibold text-blue-900">TriadGo Global Trade Solutions</p>
            <p>Jl. Sudirman No. 123, Jakarta 12345, Indonesia &middot; admin@triadgo.com</p>
        </footer>
    </article>
@endsection
