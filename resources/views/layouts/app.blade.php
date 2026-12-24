<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'TriadGO') | TriadGO</title>
    <link rel="icon" href="{{ asset('tglogo.png') }}">
    @vite('resources/css/app.css')
    <script src="https://cdn.tailwindcss.com"></script>
    @include('layouts.theme')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @stack('head')
</head>

<body class="home-bg min-h-screen flex flex-col">
    @if (Auth::user()?->role === 'impor')
        @include('layouts.navbarimportir')
    @elseif (Auth::user()?->role === 'ekspor')
        @include('layouts.navbarekspor')
    @else
        @include('layouts.navbarguest')
    @endif

    <main class="flex-grow w-full max-w-7xl mx-auto px-4 sm:px-6 py-8">
        @foreach (['success' => 'bg-green-100 text-green-800', 'error' => 'bg-red-100 text-red-800'] as $type => $style)
            @if (session($type))
                <p class="{{ $style }} rounded-lg px-4 py-3 mb-6" role="alert">{{ session($type) }}</p>
            @endif
        @endforeach

        @yield('content')
    </main>

    <footer class="site-footer bg-blue-900 text-blue-100 py-6 text-center text-sm">
        &copy; {{ date('Y') }} TriadGO. All rights reserved.
    </footer>

    @stack('scripts')
</body>

</html>
