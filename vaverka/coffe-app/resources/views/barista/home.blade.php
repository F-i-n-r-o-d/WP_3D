<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Barista area</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="order-card">
    <p class="eyebrow">COFFEE SHOP · STAFF</p>
    <h1>Barista area</h1>
    <p class="intro">Signed in as {{ auth()->user()->name }}.</p>
    <p><a class="text-link" href="{{ route('barista.orders.index') }}">View customer orders</a></p>
    <p><a class="text-link" href="{{ route('barista.products.index') }}">Manage drinks menu</a></p>
    <form method="POST" action="{{ route('barista.logout') }}">
        @csrf
        <button class="secondary-button" type="submit">Sign out</button>
    </form>
</main>
</body>
</html>
