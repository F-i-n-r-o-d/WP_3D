{{-- One page for every error. It does not use the app layout: an error can happen before the
     session starts, and then the header would not know who is signed in. --}}
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#111316">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@62..125,400..900&family=Barlow:wght@400;500;600;700&display=swap">
    <title>@yield('title') – Neuroauta</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="error-page">
    <header class="site-header">
        <div class="container">
            <a href="{{ url('/') }}" class="logo">Neuroauta</a>
        </div>
    </header>
    <main class="error-stage">
        <div class="container">
            <p class="error-code" aria-hidden="true">@yield('code')</p>
            <div class="plate">
                <h1>@yield('title')</h1>
                <p class="kicker">Chyba @yield('code')</p>
            </div>
            <p class="lead">@yield('text')</p>
            <p class="home-actions">
                <a class="button" href="{{ url('/') }}">Zpět na start</a>
                <a href="{{ url('/tracks') }}">Vybrat trať</a>
            </p>
        </div>
    </main>
</body>
</html>
