@include('layouts.navbar', [
    'home' => route('importir'),
    'cart' => true,
    'links' => [
        'Home' => route('importir'),
        'Catalog' => route('catalog'),
        'Request' => route('importir.request.form'),
        'Transactions' => route('transactions.index'),
    ],
])
<script src="{{ asset('js/cart-navbar.js') }}?v={{ filemtime(public_path('js/cart-navbar.js')) }}"></script>
