{{-- $items comes from CheckoutOrder::displayItems() --}}
<ul class="divide-y divide-gray-200">
    @foreach ($items as $item)
        <li class="flex items-center gap-4 py-4 first:pt-0 last:pb-0">
            <img src="{{ $item['image_url'] }}" alt="" loading="lazy" class="w-16 h-16 object-cover rounded-lg flex-shrink-0">
            <div class="flex-1 min-w-0">
                <h3 class="font-semibold text-blue-900">{{ $item['name'] }}</h3>
                <p class="text-sm text-gray-500">
                    {{ $order->money($item['price']) }} &times; {{ $item['quantity'] }}
                    @if ($item['weight']) &middot; {{ $item['weight'] }} kg each @endif
                </p>
            </div>
            <span class="font-semibold text-blue-900 whitespace-nowrap">{{ $order->money($item['total']) }}</span>
        </li>
    @endforeach
</ul>
