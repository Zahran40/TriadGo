<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Checkout | TriadGO</title>
    <link rel="icon" href="{{ asset('tglogo.png') }}">
    <script>
        // The app opens this page with its own light or dark theme
        if (['#dark', '#light'].includes(location.hash)) localStorage.setItem('darkMode', location.hash === '#dark' ? 'enabled' : 'disabled');
    </script>
    @include('layouts.theme')
    <link rel="stylesheet" href="{{ asset('css/pay.css') }}?v={{ filemtime(public_path('css/pay.css')) }}">
</head>

@php
    $icons = [
        'card' => 'M3 6.5A1.5 1.5 0 014.5 5h15A1.5 1.5 0 0121 6.5v11a1.5 1.5 0 01-1.5 1.5h-15A1.5 1.5 0 013 17.5zM3 10h18M7 15h3',
        'qris' => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 14h2v2h-2zM14 18h2v2h-2zM18 18h2v2h-2z',
        'wallet' => 'M4 7a2 2 0 012-2h11v3M4 7v10a2 2 0 002 2h14V8H6a2 2 0 01-2-1zM16.5 13.5h.01',
        'bank' => 'M3 10l9-6 9 6M5 10v8M10 10v8M14 10v8M19 10v8M3 20h18',
        'store' => 'M4 10v10h16V10M3 10l2-6h14l2 6a3 3 0 01-6 0 3 3 0 01-6 0 3 3 0 01-6 0zM10 20v-5h4v5',
        'other' => 'M5 12h.01M12 12h.01M19 12h.01',
    ];
    $groups = [
        ['card', 'Credit or debit card', 'Visa, Mastercard, JCB, Amex', []],
        ['qris', 'QRIS', 'Scan with any Indonesian bank or e-wallet app', []],
        ['bank', 'Bank transfer', 'Virtual account', ['bca' => 'BCA', 'mandiri' => 'Mandiri', 'bni' => 'BNI', 'bri' => 'BRI', 'permata' => 'Permata']],
        ['wallet', 'E-wallet', 'GoPay, ShopeePay', ['gopay' => 'GoPay', 'shopeepay' => 'ShopeePay']],
        ['store', 'Convenience store', 'Pay in cash', ['indomaret' => 'Indomaret', 'alfamart' => 'Alfamart']],
        ['other', 'Other methods', 'Continue on the secure page of Midtrans', []],
    ];
    $rupiahText = 'Rp ' . number_format($rupiah);
    $done = $order->status !== 'pending';
@endphp

<body class="pay">
    <div class="pay-layout">
        <section class="pay-summary" aria-label="Order summary">
            <div class="pay-inner">
                <div class="pay-brand">
                    @unless ($inApp)
                        <a href="{{ route('transactions.show', $order->order_id) }}" aria-label="Back to the order"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7" /></svg></a>
                    @endunless
                    <img src="{{ asset('tglogo.png') }}" alt=""><strong>TriadGO</strong>
                </div>
                <p class="pay-muted">Total to pay</p>
                <p class="pay-total">{{ $order->money($order->total_amount) }}</p>
                @if ($order->currency !== 'IDR')
                    <p class="pay-muted">Charged in Indonesian rupiah: {{ $rupiahText }}</p>
                @endif

                <details class="pay-details" open>
                    <summary>Order {{ $order->order_id }}</summary>
                    <ul>
                        @foreach ($order->displayItems() as $item)
                            <li>
                                <img src="{{ $item['image_url'] }}" alt="">
                                <span><strong>{{ $item['name'] }}</strong><small>Qty {{ $item['quantity'] }} &times; {{ $order->money($item['price']) }}</small></span>
                                <span>{{ $order->money($item['total']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <dl>
                        <div><dt>Subtotal</dt><dd>{{ $order->money($order->subtotal) }}</dd></div>
                        <div><dt>Shipping</dt><dd>{{ $order->money($order->shipping_cost) }}</dd></div>
                        <div><dt>Tax</dt><dd>{{ $order->money($order->tax_amount) }}</dd></div>
                        <div class="sum"><dt>Total</dt><dd>{{ $order->money($order->total_amount) }}</dd></div>
                    </dl>
                </details>
            </div>
        </section>

        <main class="pay-form">
            <div class="pay-inner">
                @if ($done)
                    <div class="pay-state">
                        <h1>{{ $order->status === 'paid' ? 'Payment received' : 'This order can no longer be paid' }}</h1>
                        <p>{{ $order->status === 'paid' ? 'Thank you. The exporter has been notified and prepares your shipment.' : 'The payment time has passed or the order was closed. The products in your cart can be ordered again.' }}</p>
                        @unless ($inApp)
                            <a class="pay-button" href="{{ route('transactions.show', $order->order_id) }}">View Order</a>
                        @endunless
                    </div>
                @else
                    <p class="pay-clock">Pay within <strong id="clock">--:--</strong></p>

                    <form id="methods" novalidate @if ($charge) hidden @endif>
                        <h1>Payment method</h1>
                        <div class="pay-methods">
                            @foreach ($groups as $i => [$key, $title, $text, $choices])
                                <div class="pay-method">
                                    <label>
                                        <input type="radio" name="group" value="{{ $key }}" @checked($i === 0)>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icons[$key] }}" /></svg>
                                        <span><strong>{{ $title }}</strong><small>{{ $text }}</small></span>
                                    </label>
                                    @if ($key === 'card')
                                        <div class="pay-extra">
                                            {{-- No name attributes: card data never goes to our server --}}
                                            <label class="pay-field">Card number
                                                <input id="cardNumber" inputmode="numeric" autocomplete="cc-number" placeholder="1234 1234 1234 1234" maxlength="23"></label>
                                            <div class="pay-row">
                                                <label class="pay-field">Expiry date
                                                    <input id="cardExpiry" inputmode="numeric" autocomplete="cc-exp" placeholder="MM / YY" maxlength="7"></label>
                                                <label class="pay-field">Security code
                                                    <input id="cardCvc" inputmode="numeric" autocomplete="cc-csc" placeholder="CVC" maxlength="4"></label>
                                            </div>
                                        </div>
                                    @elseif ($choices)
                                        <div class="pay-extra pay-choices">
                                            @foreach ($choices as $value => $label)
                                                <label><input type="radio" name="{{ $key }}" value="{{ $value }}" @checked($loop->first)><span>{{ $label }}</span></label>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <p class="pay-error" id="error" role="alert" hidden></p>
                        <button class="pay-button" id="payButton">Pay {{ $rupiahText }}</button>
                        <p class="pay-note"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 11V8a5 5 0 0110 0v3M5 11h14v9H5z" /></svg>Encrypted and processed by Midtrans. TriadGO never sees your card number.</p>
                    </form>

                    <div id="instructions" @unless ($charge) hidden @endunless></div>
                @endif
            </div>
        </main>
    </div>

    @if ($done && $inApp)
        <script>window.TriadGo?.postMessage(@js($order->status)); // the app closes this page</script>
    @endif
    @unless ($done)
        <script id="midtrans-script" src="https://api.midtrans.com/v2/assets/js/midtrans-new-3ds.min.js"
            data-environment="{{ config('midtrans.is_production') ? 'production' : 'sandbox' }}" data-client-key="{{ config('midtrans.client_key') }}"></script>
        <script>
            window.payment = {
                charge: @json($charge),
                amount: @json($rupiahText),
                chargeUrl: @json($chargeUrl),
                statusUrl: @json($statusUrl),
                doneUrl: @js($inApp ? null : ['paid' => route('checkout.success', $order->order_id), 'other' => route('checkout.error', $order->order_id)]),
                secondsLeft: {{ max(0, (int) now()->diffInSeconds($order->paymentExpiresAt())) }},
            };
        </script>
        <script defer src="{{ asset('js/pay.js') }}?v={{ filemtime(public_path('js/pay.js')) }}"></script>
    @endunless
</body>
</html>
