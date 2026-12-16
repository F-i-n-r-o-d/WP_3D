<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <title>Registrace</title>
</head>
<body>
    <h1>Vytvořit účet</h1>

    @if ($errors->any())
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('register') }}">
        @csrf

        <label for="name">Jméno</label>
        <input id="name" name="name" value="{{ old('name') }}" required>

        <label for="email">E-mail</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required>

        <label for="password">Heslo</label>
        <input id="password" name="password" type="password" required>

        <label for="password_confirmation">Potvrdit heslo</label>
        <input id="password_confirmation" name="password_confirmation" type="password" required>

        <button type="submit">Registrovat se</button>
    </form>

    <p><a href="{{ route('login') }}">Už mám účet</a></p>
</body>
</html>