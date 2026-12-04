@extends('layouts.app')

@section('title', 'Přihlášení')

@section('content')
    <h1>Přihlášení</h1>

    <form method="POST" action="{{ route('login') }}" class="form">
        @csrf

        <label for="email">E-mail</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email">
        @error('email') <p class="error">{{ $message }}</p> @enderror

        <label for="password">Heslo</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">

        <label class="checkbox"><input name="remember" type="checkbox"> Zůstat přihlášený</label>

        <button type="submit">Přihlásit</button>
    </form>

    <p>Nemáš účet? <a href="{{ route('register') }}">Zaregistruj se</a>.</p>
@endsection
