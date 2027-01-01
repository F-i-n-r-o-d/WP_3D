@extends('layouts.app')

@section('content')
    <h1>Evidence výdajů</h1>

    @auth
        <p>Ahoj {{ auth()->user()->name }}, jsi přihlášen.</p>

        <a href="{{ route('expenses.index') }}" class="btn btn-primary">Moje výdaje</a>
        <a href="{{ route('expenses.create') }}" class="btn btn-outline-primary">Přidat výdaj</a>
    @else
        <p>Vítej v aplikaci pro evidenci výdajů.</p>

        <a href="/login" class="btn btn-primary">Přihlásit se</a>
        <a href="/register" class="btn btn-outline-primary">Registrace</a>
    @endauth
@endsection
