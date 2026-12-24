@include('layouts.navbar', [
    'home' => route('ekspor'),
    'links' => [
        'Home' => route('ekspor'),
        'My Products' => route('myproduct'),
        'Request' => route('eksportir.request.list'),
        'Transactions' => route('eksportir.transactions.index'),
    ],
])
