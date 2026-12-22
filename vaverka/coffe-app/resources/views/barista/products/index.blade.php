<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage drinks</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="order-card">
    <p class="eyebrow">COFFEE SHOP · STAFF</p>
    <h1>Drinks menu</h1>
    <p class="intro">Add and update the drinks customers can order.</p>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())
        <div class="error-summary" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <a class="primary-button menu-action" href="{{ route('barista.products.create') }}">Add a drink</a>
    @forelse ($products as $product)
        <section class="catalog-row">
            <h2>{{ $product->name }}</h2>
            <a class="text-link" href="{{ route('barista.products.edit', $product) }}">Edit</a>
            <form method="POST" action="{{ route('barista.products.destroy', $product) }}">
                @csrf
                @method('DELETE')
                <button class="remove-item" type="submit">Remove</button>
            </form>
        </section>
    @empty
        <p>No drinks have been added yet.</p>
    @endforelse
    <p><a class="text-link" href="{{ route('barista.home') }}">Back to barista area</a></p>
</main>
</body>
</html>
