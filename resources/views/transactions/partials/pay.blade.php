{{-- "Pay Now" for an order that is waiting for payment --}}
@if ($order->status === 'pending')
    <a href="{{ route('payment.show', $order->order_id) }}" class="px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold transition-colors">Pay Now</a>
@endif
