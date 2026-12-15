@extends('auth.layout')

@section('title', $register ? 'Registrace' : 'Přihlášení')

@section('content')
    <h1>@yield('title')</h1>

    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="post" action="{{ route($register ? 'register' : 'login') }}">
        @csrf
        @if ($register)
            <p>
                <label for="name">Jméno</label>
                <input id="name" name="name" value="{{ old('name') }}" autocomplete="name" required>
            </p>
        @endif
        <p>
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required>
        </p>
        <p>
            <label for="password">Heslo</label>
            <input id="password" name="password" type="password"
                autocomplete="{{ $register ? 'new-password' : 'current-password' }}" required>
        </p>
        @if ($register)
            <p>
                <label for="password_confirmation">Heslo znovu</label>
                <input id="password_confirmation" name="password_confirmation" type="password"
                    autocomplete="new-password" required>
            </p>
        @endif
        <button type="submit">{{ $register ? 'Vytvořit účet' : 'Přihlásit se' }}</button>
    </form>
@endsection
