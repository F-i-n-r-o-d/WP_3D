<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Neuronová auta se učí jezdit genetickým algoritmem. Vyber trať, pusť trénink a sleduj, jestli porazí rekord.">
    <meta name="theme-color" content="#111316">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@62..125,400..900&family=Barlow:wght@400;500;600;700&display=swap">
    <title>@yield('title', 'Neuroauta') – Neuroauta</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a href="{{ route('home') }}" class="logo">Neuroauta</a>
            <nav class="site-nav" aria-label="Hlavní">
                <a href="{{ route('tracks.index') }}" @if (request()->routeIs('tracks.*')) aria-current="page" @endif>Tratě</a>
                <a href="{{ route('study') }}" @if (request()->routeIs('study')) aria-current="page" @endif>Jak to funguje</a>
                @auth
                    <a href="{{ route('campaign.page') }}" @if (request()->routeIs('campaign.*')) aria-current="page" @endif>Kampaň</a>
                    <a href="{{ route('runs.index') }}" @if (request()->routeIs('runs.*')) aria-current="page" @endif>Moje tréninky</a>
                    @can('administer')
                        <a href="{{ route('admin.users') }}" @if (request()->routeIs('admin.*')) aria-current="page" @endif>Správa</a>
                    @endcan
                @endauth
            </nav>
            <div class="site-user">
                @auth
                    <span>{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="link-button">Odhlásit</button>
                    </form>
                @else
                    <a href="{{ route('login') }}">Přihlásit</a>
                    <a class="ghost-button" href="{{ route('register') }}">Registrace</a>
                @endauth
            </div>
        </div>
    </header>

    <main class="container">
        @if (session('status'))
            <p class="flash" role="status">{{ session('status') }}</p>
        @endif
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="container">
            <span class="logo">Neuroauta</span>
            <p>Školní projekt · Laravel 12 · neuronová síť a genetický algoritmus v čistém PHP</p>
        </div>
    </footer>
</body>
</html>
