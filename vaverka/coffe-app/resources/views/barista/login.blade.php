<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Barista sign in</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="order-card">
    <p class="eyebrow">COFFEE SHOP · STAFF</p>
    <h1>Barista sign in</h1>

    @if ($errors->any())
        <div class="error-summary" role="alert">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('barista.login.store') }}">
        @csrf
        <label>Email
            <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username">
        </label>
        <label>Password
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button class="primary-button" type="submit">Sign in</button>
    </form>
    <p><a class="text-link" href="{{ route('customer.login') }}">Sign in with a customer account</a></p>
</main>
</body>
</html>
