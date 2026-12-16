@extends('layouts.app')

@section('title', 'Registrace')

@section('content')
    <div class="auth">
        <div class="auth-form">
            <h1>Registrace</h1>

            @include('auth.google')

            <form method="POST" action="{{ route('register') }}" class="form">
                @csrf

                <label for="name">Jméno</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required autocomplete="name">
                @error('name') <p class="error">{{ $message }}</p> @enderror

                <label for="email">E-mail</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email">
                @error('email') <p class="error">{{ $message }}</p> @enderror

                <label for="password">Heslo (aspoň 8 znaků)</label>
                <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
                @error('password') <p class="error">{{ $message }}</p> @enderror

                <label for="password_confirmation">Heslo znovu</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">

                <button type="submit">Vytvořit účet</button>
            </form>

            <p class="auth-other">Už máš účet? <a href="{{ route('login') }}">Přihlas se</a>.</p>
        </div>

        @include('auth._aside')
    </div>
@endsection
