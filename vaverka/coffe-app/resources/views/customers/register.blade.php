<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create customer account</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="order-card">
    <p class="eyebrow">COFFEE SHOP · CUSTOMER</p>
    <h1>Create your account</h1>
    <p class="intro">Your account keeps your orders together and tells us which cubicle to deliver to.</p>
    @if ($errors->any())
        <div class="error-summary" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <form method="POST" action="{{ route('customer.register.store') }}">
        @csrf
        <label>Name<input name="name" value="{{ old('name') }}" required autocomplete="name"></label>
        <label>Email<input type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></label>
        <label>Cubicle number<input type="number" name="cubicle_number" value="{{ old('cubicle_number') }}" min="1" max="65535" required></label>
        <label>Password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <label>Confirm password<input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
        <button class="primary-button" type="submit">Create account</button>
    </form>
    <p><a class="text-link" href="{{ route('customer.login') }}">Already have an account? Sign in</a></p>
</main>
</body>
</html>
