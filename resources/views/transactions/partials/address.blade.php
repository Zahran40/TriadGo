<address class="not-italic text-blue-900 leading-relaxed">
    <strong>{{ $order->name }}</strong><br>
    {{ $order->address }}<br>
    {{ $order->city }}, {{ $order->state }} {{ $order->zip_code }}<br>
    {{ $order->country }}<br>
    <span class="text-gray-500 break-all">{{ $order->email }}</span><br>
    <span class="text-gray-500">{{ $order->phone }}</span>
</address>
