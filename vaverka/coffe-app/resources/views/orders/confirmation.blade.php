<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order received</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="order-card confirmation">
    <p class="eyebrow">ORDER RECEIVED</p>
    <h1>Thanks for your order!</h1>
    <p class="intro">Your order is now <strong>{{ $order->status->value }}</strong>.</p>
    <h2>Your drinks</h2>
    <ul class="order-list">
        @foreach ($order->items as $item)
            <li><span>{{ $item->name }}</span><span>× {{ $item->quantity }}</span></li>
        @endforeach
    </ul>
    <p class="order-code-label">Keep this order code</p>
    <p class="order-code">{{ $order->public_id }}</p>
    <a class="text-link" href="{{ route('orders.create') }}">Place another order</a>
</main>
</body>
</html>
