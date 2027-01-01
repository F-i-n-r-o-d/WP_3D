<!doctype html>
<html lang="cs">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Autoservis')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <header class="topbar">
        <a class="brand" href="{{ route('dashboard') }}">
            <span class="brand-mark">A</span>
            <span>Autoservis<small>Evidence servisu</small></span>
        </a>

        @auth
        <nav class="navigation">
            <a class="{{ request()->routeIs('customers.*') ? 'active' : '' }}"
                href="{{ route('customers.index') }}">Zákazníci</a>

            <a class="{{ request()->routeIs('vehicles.*') ? 'active' : '' }}"
                href="{{ route('vehicles.index') }}">Vozidla</a>
        </nav>
        
        <div class="user-menu">
            <span>{{ auth()->user()->name }}</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="button button-quiet" type="submit">Odhlásit</button>
            </form>
        </div>
        @endauth
    </header>

    <main class="page">
        @if (session('success'))
        <div class="notice notice-success">{{ session('success') }}</div>
        @endif

        @if (session('error'))
        <div class="notice notice-error">{{ session('error') }}</div>
        @endif

        @yield('content')
    </main>
</body>

</html>