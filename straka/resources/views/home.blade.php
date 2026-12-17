@extends('layouts.app')

@section('content')
    <h1>Evidence výdajů</h1>

    @auth
        <p>Ahoj {{ auth()->user()->name }}, jsi přihlášen.</p>
    @else
        <p>Vítej v aplikaci pro evidenci výdajů.</p>

        <a href="/login" class="btn btn-primary">Přihlásit se</a>
        <a href="/register" class="btn btn-outline-primary">Registrace</a>
    @endauth
@endsection
