{{-- Shared navbar. $links = [label => url], $home = url of the logo --}}
@php $user = Auth::user(); @endphp
@auth
    <meta name="user-id" content="{{ $user->user_id }}">
@endauth
<header class="bg-white shadow-md sticky top-0 z-50">
    <div class="container mx-auto px-4 sm:px-6 py-4 flex justify-between items-center">
        <a href="{{ $home }}" class="flex items-center" aria-label="TriadGo home">
            <img src="{{ asset('tglogo.png') }}" alt="" class="site-logo mr-2" />
            <span class="text-2xl font-bold gradient-move">Triad</span>
            <span class="text-2xl font-bold gradient-move">Go</span>
        </a>

        <nav class="hidden lg:flex items-center space-x-6 text-blue-700 font-semibold">
            @foreach ($links as $label => $url)
                <a href="{{ $url }}" class="hover:text-orange-500 transition nav-gradient-move">{{ $label }}</a>
            @endforeach
            @auth
                <a href="{{ route('user.profile') }}" class="inline-flex items-center hover:text-orange-500 transition nav-gradient-move">
                    Account
                    <img src="{{ $user->avatar_url }}" alt="" style="width: 40px; height: 40px;"
                        class="inline-block ml-2 rounded-full object-cover border-2 border-blue-200" />
                </a>
            @endauth
            @if (!empty($cart))
                <a href="{{ route('formimportir') }}" class="hover:text-orange-500 transition nav-gradient-move relative">
                    <svg class="w-6 h-6 inline-block" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4m0 0L7 13m0 0l-1.8 1.8M7 13v6a2 2 0 002 2h7.5"></path>
                    </svg>
                    Cart
                    <span class="cart-count absolute -top-2 -right-2 bg-red-500 text-white text-xs rounded-full h-5 w-5 flex items-center justify-center hidden">0</span>
                </a>
            @endif
            @guest
                <a href="{{ route('login') }}" class="px-4 py-1.5 bg-blue-400 rounded-md hover:bg-blue-600 transition pulse-on-hover" style="color:#fff">Login</a>
                <a href="{{ route('signup') }}" class="px-4 py-1.5 bg-amber-500 rounded-md hover:bg-amber-600 transition pulse-on-hover" style="color:#fff">Register</a>
            @endguest
        </nav>

        <div class="flex items-center space-x-3 sm:space-x-4">
            @auth
                <div id="notifications" class="relative">
                    <button type="button" id="notificationBell" class="relative p-2 rounded-full" aria-label="Notifications" aria-expanded="false">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" />
                        </svg>
                        <span id="notificationCount" class="absolute top-0 right-0 bg-red-500 text-white text-xs rounded-full h-5 min-w-[1.25rem] px-1 flex items-center justify-center hidden">0</span>
                    </button>
                    <div id="notificationPanel" class="notification-panel" hidden>
                        <div class="flex justify-between items-center px-4 py-3">
                            <strong>Notifications</strong>
                            <button type="button" id="notificationReadAll" style="font-size: 13px">Mark all as read</button>
                        </div>
                        <div id="notificationList"></div>
                    </div>
                </div>
            @endauth

            @include('layouts.theme-toggle')

            <button type="button" id="openSidebarBtn" class="lg:hidden text-blue-700" aria-label="Open menu">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 wiggle" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 8h16M4 16h16" />
                </svg>
            </button>

            @auth
                <form action="{{ route('logout') }}" method="POST" class="hidden lg:inline">
                    @csrf
                    <button type="button" id="logoutBtn" class="bg-red-600 hover:bg-red-700 font-bold py-2 px-4 rounded transition" style="color:#fff">Logout</button>
                </form>
            @endauth
        </div>
    </div>
</header>

<!-- Mobile menu -->
<div id="mobileSidebar" class="fixed inset-0 z-50 hidden" style="background: rgba(0, 0, 0, .45)">
    <div class="navbar-background fixed top-0 right-0 w-64 h-full shadow-lg p-6 flex flex-col">
        <button type="button" id="closeSidebar" class="self-end mb-8 text-2xl text-blue-700" aria-label="Close menu">&times;</button>
        @foreach ($links as $label => $url)
            <a href="{{ $url }}" class="mb-4 text-blue-700 font-semibold hover:text-orange-500 transition">{{ $label }}</a>
        @endforeach
        @if (!empty($cart))
            <a href="{{ route('formimportir') }}" class="mb-4 text-blue-700 font-semibold hover:text-orange-500 transition">
                Cart <span class="cart-count ml-1 bg-red-500 text-white text-xs rounded-full h-5 w-5 inline-flex items-center justify-center hidden">0</span>
            </a>
        @endif
        @auth
            <a href="{{ route('user.profile') }}" class="mb-4 text-blue-700 font-semibold hover:text-orange-500 transition">Account</a>
            <form method="POST" action="{{ route('logout') }}" class="mt-auto">
                @csrf
                <button type="button" id="logoutBtnMobile" class="w-full px-4 py-2 bg-red-500 text-white rounded-md font-semibold hover:bg-red-600 transition">Logout</button>
            </form>
        @else
            <a href="{{ route('login') }}" class="mb-3 px-4 py-2 bg-blue-400 text-white text-center rounded-md font-semibold hover:bg-blue-600 transition">Login</a>
            <a href="{{ route('signup') }}" class="px-4 py-2 bg-amber-500 text-white text-center rounded-md font-semibold hover:bg-amber-600 transition">Register</a>
        @endauth
    </div>
</div>
