<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Place a coffee order</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="order-card">
    <p class="eyebrow">COFFEE SHOP</p>
    <h1>What can we make for you?</h1>
    <p class="intro">Add each drink and how many you would like.</p>
    @if (auth()->check() && auth()->user()->is_barista)
        <p>You are signed in with a barista account. Use a customer account to place an order.</p>
        <p><a class="text-link" href="{{ route('barista.orders.index') }}">View customer orders</a></p>
        <form method="POST" action="{{ route('barista.logout') }}">
            @csrf
            <button class="secondary-button" type="submit">Sign out of barista account</button>
        </form>
    @else
        @auth
            <p>Signed in as {{ auth()->user()->name }} · Cubicle {{ auth()->user()->cubicle_number }} · <a href="{{ route('orders.index') }}">Your orders</a></p>
        @else
            <p><a href="{{ route('customer.register') }}">Create a customer account</a> or <a href="{{ route('customer.login') }}">sign in</a> to place an order.</p>
        @endauth

    @if ($errors->any())
        <div class="error-summary" role="alert">
            <p>Please check your order:</p>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if ($products->isEmpty())
        <p role="status">There are no drinks on the menu right now. Please check back later.</p>
    @else

    <form method="POST" action="{{ route('orders.store') }}" id="order-form">
        @csrf
        <div id="order-items">
            @foreach (old('items', [['name' => '', 'quantity' => 1]]) as $index => $item)
                <fieldset class="item-row">
                    <legend>Drink <span class="item-number">{{ $index + 1 }}</span></legend>
                    <label>Drink
                        <select name="items[{{ $index }}][product_id]" required>
                            <option value="">Choose a drink</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected((string) ($item['product_id'] ?? '') === (string) $product->id)>{{ $product->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Quantity
                        <input name="items[{{ $index }}][quantity]" type="number" value="{{ $item['quantity'] ?? 1 }}" min="1" max="65535" required>
                    </label>
                    <button class="remove-item" type="button" aria-label="Remove drink {{ $index + 1 }}">Remove</button>
                </fieldset>
            @endforeach
        </div>
        <button class="secondary-button" type="button" id="add-item">+ Add another drink</button>
        <button class="primary-button" type="submit">Place order</button>
    </form>
    @endif
</main>
<template id="item-template">
    <fieldset class="item-row">
        <legend>Drink <span class="item-number"></span></legend>
        <label>Drink
            <select data-field="product_id" required>
                <option value="">Choose a drink</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Quantity
            <input data-field="quantity" type="number" value="1" min="1" max="65535" required>
        </label>
        <button class="remove-item" type="button">Remove</button>
    </fieldset>
</template>
    @endif
</body>
</html>
