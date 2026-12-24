{{-- <x-status :value="$order->status" /> or <x-status shipping :order="$order" /> --}}
@props(['value' => null, 'shipping' => false, 'order' => null])
@php
    $value = $shipping ? $order->shipping_status : $value;
    $label = $shipping ? $order->shipping_label : ucfirst((string) $value);
    $style = [
        'pending' => 'bg-yellow-100 text-yellow-800',
        'processing' => 'bg-blue-100 text-blue-800',
        'shipped' => 'bg-indigo-100 text-indigo-800',
        'in_transit' => 'bg-indigo-100 text-indigo-800',
        'paid' => 'bg-green-100 text-green-800',
        'approved' => 'bg-green-100 text-green-800',
        'fulfilled' => 'bg-green-100 text-green-800',
        'delivered' => 'bg-green-100 text-green-800',
        'failed' => 'bg-red-100 text-red-800',
        'rejected' => 'bg-red-100 text-red-800',
    ][$value] ?? 'bg-gray-100 text-gray-700';
@endphp
<span {{ $attributes->merge(['class' => "inline-flex px-3 py-1 text-xs font-semibold rounded-full whitespace-nowrap $style"]) }}>{{ $label }}</span>
