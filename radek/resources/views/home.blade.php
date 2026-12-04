@extends('layouts.app')

@section('title', 'Úvod')

@section('content')
    <h1>Neuroauta</h1>
    <p class="lead">Nakresli trať a sleduj, jak se na ní auta s malou neuronovou sítí učí jezdit. Každá generace je o kousek lepší.</p>

    @auth
        <a class="button" href="{{ route('tracks.index') }}">Vybrat trať</a>
    @else
        <p class="home-actions">
            <a class="button" href="{{ route('register') }}">Vytvořit účet</a>
            <a href="{{ route('login') }}">Už mám účet</a>
        </p>
    @endauth
@endsection
