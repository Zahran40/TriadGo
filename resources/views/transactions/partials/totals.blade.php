<dl class="text-sm">
    <x-row label="Subtotal">{{ $order->money($order->subtotal) }}</x-row>
    <x-row label="Shipping">{{ $order->money($order->shipping_cost) }}</x-row>
    <x-row label="Tax">{{ $order->money($order->tax_amount) }}</x-row>
    @if ($order->discount_amount > 0)
        <x-row label="Discount">-{{ $order->money($order->discount_amount) }}</x-row>
    @endif
    <x-row label="Total" class="border-t border-gray-200 mt-2 pt-3 text-lg font-bold">{{ $order->money($order->total_amount) }}</x-row>
</dl>
