@extends('layouts.app')

@section('title', 'Přihlášení')

@section('content')
<div class="auth-page">
    <div class="card auth-card">
        <h1>Přihlášení</h1>

        @if ($errors->any())
            <div class="notice notice-error">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('login') }}">
            @csrf

            <div class="form-row">
                <label for="email">E-mail</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required>
            </div>

            <div class="form-row">
                <label for="password">Heslo</label>
                <input id="password" name="password" type="password" required>
            </div>

            <button type="submit">Přihlásit se</button>
        </form>

        <p class="muted">Ještě nemáš účet? <a href="{{ route('register') }}">Zaregistruj se</a></p>
    </div>
</div>
@endsection