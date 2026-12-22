<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order status</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="order-card confirmation">
    <p class="eyebrow">ORDER STATUS</p>
    <h1>Your order</h1>
    <p class="intro">Current status: <strong>{{ $order->status->value }}</strong>.</p>
    <p>Cubicle: <strong>{{ $order->user->cubicle_number }}</strong></p>
    <h2>Your drinks</h2>
    <ul class="order-list">
        @foreach ($order->items as $item)
            <li><span>{{ $item->name }}</span><span>× {{ $item->quantity }}</span></li>
        @endforeach
    </ul>
    <p class="order-code-label">Order code</p>
    <p class="order-code">{{ $order->public_id }}</p>
    <a class="text-link" href="{{ route('orders.status', $order->public_id) }}">Refresh status</a>
    <a class="text-link" href="{{ route('orders.index') }}">Your orders</a>
    <a class="text-link" href="{{ route('orders.create') }}">Place another order</a>
</main>
</body>
</html>
