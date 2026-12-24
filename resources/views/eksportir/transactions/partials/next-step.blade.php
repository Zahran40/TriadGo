{{-- Button for the next shipping step; the server accepts it for paid orders only --}}
@php
    $next = ['pending' => 'processing', 'processing' => 'shipped', 'shipped' => 'in_transit', 'in_transit' => 'delivered'][$order->shipping_status] ?? null;
    $nextLabel = ['processing' => 'Start Processing', 'shipped' => 'Mark as Shipped', 'in_transit' => 'Mark as In Transit', 'delivered' => 'Mark as Delivered'][$next] ?? null;
    $voyage ??= $order->voyage();
    $nextPorts = $voyage && in_array($order->shipping_status, ['shipped', 'in_transit']) ? array_slice($voyage['ports'], $voyage['current'] + 1) : [];
    if ($voyage && $next === 'in_transit') {
        [$next, $nextLabel] = ['delivered', 'Mark as Delivered'];
    }
@endphp
@if ($order->status === 'paid' && $nextPorts)
    {{-- Usually the next port; a later one can be chosen when the ship did not call at every port --}}
    <form class="port-form flex flex-wrap gap-2" data-order="{{ $order->order_id }}">
        <select name="port" aria-label="Port the ship has reached" class="border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white text-gray-900 max-w-full">
            @foreach ($nextPorts as $port)
                <option value="{{ $port['code'] }}">{{ $port['name'] }}, {{ $port['country'] }}</option>
            @endforeach
        </select>
        <button class="px-4 py-2 text-sm bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold transition-colors whitespace-nowrap">Report Arrival</button>
    </form>
    @once
        @push('scripts')
            <script>
                document.querySelectorAll('.port-form').forEach((form) => form.addEventListener('submit', (event) => {
                    event.preventDefault();
                    const { port } = form.elements;
                    site.confirm(`Arrived at ${port.selectedOptions[0].text}?`, 'The importer will be notified and sees the ship at this port. This step cannot be undone.').then((yes) => {
                        if (!yes) return;
                        site.send(`/eksportir/transactions/${encodeURIComponent(form.dataset.order)}/update-status`, { shipping_status: 'in_transit', port: port.value })
                            .then(() => location.reload())
                            .catch((error) => site.error(error.message));
                    });
                }));
            </script>
        @endpush
    @endonce
@elseif ($order->status === 'paid' && $next)
    <button type="button" data-order="{{ $order->order_id }}" data-next="{{ $next }}" data-label="{{ $nextLabel }}"
        class="ship-button {{ $class ?? 'px-3 py-1.5 text-xs' }} bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold transition-colors whitespace-nowrap">{{ $nextLabel }}</button>
    @once
        @push('scripts')
            <script>
                document.querySelectorAll('.ship-button').forEach((button) => button.addEventListener('click', () => {
                    const { order, next, label } = button.dataset;
                    site.confirm(`${label}?`, `The importer will be notified. This step cannot be undone. Order ${order}`).then((yes) => {
                        if (!yes) return;
                        button.disabled = true;
                        site.send(`/eksportir/transactions/${encodeURIComponent(order)}/update-status`, { shipping_status: next })
                            .then(() => location.reload())
                            .catch((e) => { button.disabled = false; site.error(e.message); });
                    });
                }));
            </script>
        @endpush
    @endonce
@endif
