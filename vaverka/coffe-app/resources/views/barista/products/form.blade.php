<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $product->exists ? 'Edit drink' : 'Add a drink' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="order-card">
    <p class="eyebrow">COFFEE SHOP · STAFF</p>
    <h1>{{ $product->exists ? 'Edit drink' : 'Add a drink' }}</h1>
    @if ($errors->any())
        <div class="error-summary" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <form method="POST" action="{{ $product->exists ? route('barista.products.update', $product) : route('barista.products.store') }}">
        @csrf
        @if ($product->exists) @method('PUT') @endif
        <label>Drink name
            <input name="name" value="{{ old('name', $product->name) }}" maxlength="255" required autocomplete="off" autofocus>
        </label>
        <button class="primary-button" type="submit">{{ $product->exists ? 'Save changes' : 'Add drink' }}</button>
    </form>
    <p><a class="text-link" href="{{ route('barista.products.index') }}">Back to drinks menu</a></p>
</main>
</body>
</html>
