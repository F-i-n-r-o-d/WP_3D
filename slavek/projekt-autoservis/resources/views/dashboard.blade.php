<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <title>Autoservis</title>
</head>
<body>
    <h1>Autoservis</h1>
    <p>Přihlášený uživatel: {{ auth()->user()->name }}</p>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Odhlásit se</button>
    </form>
</body>
</html>