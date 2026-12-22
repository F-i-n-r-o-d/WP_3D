<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your orders</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="order-card">
    <p class="eyebrow">CUSTOMER ACCOUNT · CUBICLE {{ auth()->user()->cubicle_number }}</p>
    <h1>Your orders</h1>
    <p class="intro">Hi {{ auth()->user()->name }}, here are your orders and their latest status.</p>
    @forelse ($orders as $order)
        <section class="order-summary">
            <h2>Order {{ $order->public_id }}</h2>
            <p>Status: <strong>{{ $order->status->value }}</strong></p>
            <ul class="order-list">@foreach ($order->items as $item)<li><span>{{ $item->name }}</span><span>× {{ $item->quantity }}</span></li>@endforeach</ul>
            <a class="text-link" href="{{ route('orders.status', $order->public_id) }}">View status</a>
        </section>
    @empty
        <p>You have not placed any orders yet.</p>
    @endforelse
    <a class="text-link" href="{{ route('orders.create') }}">Place another order</a>
    <form method="POST" action="{{ route('customer.logout') }}">@csrf<button class="secondary-button" type="submit">Sign out</button></form>
</main>
</body>
</html>
