<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <title>Detail zákazníka</title>
</head>
<body>
    <h1>{{ $customer->name }}</h1>

    @if (session('success'))
        <p>{{ session('success') }}</p>
    @endif

    <p>Telefon: {{ $customer->phone }}</p>
    <p>E-mail: {{ $customer->email ?? 'Neuveden' }}</p>

    <p><a href="{{ route('customers.edit', $customer) }}">Upravit</a></p>
    <p><a href="{{ route('customers.index') }}">Zpět na zákazníky</a></p>
</body>
</html>