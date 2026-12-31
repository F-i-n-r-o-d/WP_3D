@extends('layouts.app')

@section('title', 'Registrace')

@section('content')
<div class="auth-page">
    <div class="card auth-card">
        <h1>Vytvořit účet</h1>

        @if ($errors->any())
            <div class="notice notice-error">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('register') }}">
            @csrf

            <div class="form-row">
                <label for="name">Jméno</label>
                <input id="name" name="name" value="{{ old('name') }}" required>
            </div>

            <div class="form-row">
                <label for="email">E-mail</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required>
            </div>

            <div class="form-row">
                <label for="password">Heslo</label>
                <input id="password" name="password" type="password" required>
            </div>

            <div class="form-row">
                <label for="password_confirmation">Potvrdit heslo</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required>
            </div>

            <button type="submit">Registrovat se</button>
        </form>

        <p class="muted">Už máš účet? <a href="{{ route('login') }}">Přihlas se</a></p>
    </div>
</div>
@endsection