@extends('layouts.app')

@section('title', 'Úvod')

@section('content')
    <section class="hero">
        <div class="hero-text">
            <h1>Auta, která se učí jezdit</h1>
            <p class="lead">
                Každé auto řídí malá neuronová síť. Vidí pět paprsků ke kraji trati a rozhoduje,
                kam zatočit a kolik přidat plyn. Nejlepší auta generace mají potomky, a tak se auta
                generaci po generaci zlepšují.
            </p>
            @auth
                <a class="button" href="{{ route('tracks.index') }}">Vybrat trať</a>
            @else
                <p class="home-actions">
                    <a class="button" href="{{ route('register') }}">Vytvořit účet</a>
                    <a href="{{ route('login') }}">Už mám účet</a>
                </p>
            @endauth
        </div>

        <figure class="hero-demo">
            <div class="track-panel">
                <canvas data-demo aria-label="Ukázka: náhodná auta a předtrénované auto na lehké trati"></canvas>
            </div>
            <figcaption>
                <span class="legend-item"><span class="key key-random"></span>{{ count($demo['cars']) - 1 }} aut s náhodnou sítí z 1. generace</span>
                <span class="legend-item"><span class="key key-best"></span>předtrénované auto z {{ $demo['generation'] }}. generace</span>
            </figcaption>
        </figure>
    </section>

    @if ($presets->isNotEmpty())
        <section class="track-section">
            <h2>Předpřipravené tratě</h2>
            <ul class="track-grid">
                @foreach ($presets as $track)
                    @include('tracks._tile')
                @endforeach
            </ul>
        </section>
    @endif

    <script type="application/json" id="demo-data">@json($demo)</script>
    <script type="module" src="{{ asset('js/home.js') }}"></script>
@endsection
