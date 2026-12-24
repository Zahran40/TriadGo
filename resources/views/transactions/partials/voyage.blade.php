{{-- Ports on the route with the time the exporter reported the ship there. Needs $order and $voyage --}}
@php
    $time = fn ($date) => $date ? \Carbon\Carbon::parse($date)->timezone(config('app.timezone'))->format('d M Y, H:i') . ' WIB' : null;
    $departed = in_array($order->shipping_status, ['shipped', 'in_transit', 'delivered']);
    $lastPort = count($voyage['ports']) - 1;
@endphp
<ol class="tracking-steps">
    @foreach ($voyage['ports'] as $index => $port)
        @php $reached = $departed && $index <= $voyage['current']; @endphp
        <li class="{{ $reached ? 'done' : ($index === 0 || ($departed && $index === $voyage['current'] + 1) ? 'now' : '') }}" @if ($index === $voyage['current']) aria-current="step" @endif>
            <h3 class="font-semibold">{{ $port['name'] }}, {{ $port['country'] }}</h3>
            <p class="text-sm">
                @if ($index === 0)
                    {{ $departed ? 'Departed' : 'Port of departure. The exporter is preparing your order.' }}
                @elseif ($reached)
                    {{ $index === $voyage['current'] && $index < $lastPort ? 'The ship is here' : ($port['reached_at'] || $index === $lastPort ? 'Arrived' : 'Passed') }}
                @else
                    {{ $index === $lastPort ? 'Destination port' : ($departed && $index === $voyage['current'] + 1 ? 'Next port' : 'On the route') }}
                @endif
            </p>
            @if ($reached && $time($port['reached_at']))
                <time class="text-sm">{{ $time($port['reached_at']) }}</time>
            @endif
        </li>
    @endforeach
    <li class="{{ $order->shipping_status === 'delivered' ? 'done' : '' }}">
        <h3 class="font-semibold">Delivered</h3>
        <p class="text-sm">{{ $order->city }}, {{ $order->country }}</p>
    </li>
</ol>
