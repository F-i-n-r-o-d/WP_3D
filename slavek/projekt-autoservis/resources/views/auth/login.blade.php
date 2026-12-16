<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <title>Přihlášení</title>
</head>
<body>
    <h1>Přihlášení</h1>

    @if ($errors->any())
        <p>{{ $errors->first() }}</p>
    @endif

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <label for="email">E-mail</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required>

        <label for="password">Heslo</label>
        <input id="password" name="password" type="password" required>

        <button type="submit">Přihlásit se</button>
    </form>

    <p><a href="{{ route('register') }}">Vytvořit účet</a></p>
</body>
</html>