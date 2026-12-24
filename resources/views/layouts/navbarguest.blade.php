@include('layouts.navbar', [
    'home' => route('homepage'),
    'links' => [
        'Services' => route('homepage') . '#services',
        'About Us' => route('homepage') . '#about',
        'Testimonials' => route('homepage') . '#testimoni',
    ],
])
