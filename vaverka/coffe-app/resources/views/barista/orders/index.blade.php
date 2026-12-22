<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Customer orders</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="order-card">
    <p class="eyebrow">COFFEE SHOP · STAFF</p>
    <h1>Customer orders</h1>
    <form method="GET" action="{{ route('barista.orders.index') }}">
        <label>Filter by status
            <select name="status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->value }}</option>
                @endforeach
            </select>
        </label>
    </form>
    @forelse ($orders as $order)
        <section class="order-summary">
            <h2>Order {{ $order->public_id }}</h2>
            <p><strong>{{ $order->status->value }}</strong></p>
            <p>Customer: {{ $order->user?->name ?? 'Account unavailable' }} · Cubicle {{ $order->user?->cubicle_number ?? '—' }}</p>
            <ul class="order-list">
                @foreach ($order->items as $item)
                    <li><span>{{ $item->name }}</span><span>× {{ $item->quantity }}</span></li>
                @endforeach
            </ul>
        </section>
    @empty
        <p>No orders match this status.</p>
    @endforelse
    <p><a class="text-link" href="{{ route('barista.home') }}">Back to barista area</a></p>
</main>
</body>
</html>
