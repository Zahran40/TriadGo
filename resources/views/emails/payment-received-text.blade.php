Hello {!! $order->name !!},

We have received your payment of {!! $order->money($order->total_amount) !!}. The exporter has been notified and prepares your shipment.

Order: {!! $order->order_id !!}
@foreach ($order->displayItems() as $item)
- {!! $item['name'] !!}, {{ $item['quantity'] }} x {!! $order->money($item['price']) !!}
@endforeach

View your order: {!! route('transactions.show', $order->order_id) !!}

TriadGO
