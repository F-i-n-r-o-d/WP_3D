@extends('layouts.app')

@section('title', 'Úvod')

@section('content')
    {{-- The stage runs from one window edge to the other: the demo drives on the same striped grass as a training. --}}
    <section class="stage">
        <div class="stage-in">
            <div class="stage-text">
                <h1>Porazí tisíc neuronových aut rekord trati?</h1>
                <p class="lead">
                    Každé auto řídí malá neuronová síť. Vidí pět paprsků ke kraji trati a rozhoduje,
                    kam zatočit a kolik přidat plyn. Nejlepší auta generace mají potomky, a tak se auta
                    generaci po generaci blíží k rekordu.
                </p>
                @auth
                    @if ($lastRun)
                        @php($last = $lastRun->latestGeneration)
                        <dl class="clock stage-run">
                            <div><dt>Celkové skóre</dt><dd>{{ $last?->score !== null ? number_format($last->score, 1, ',', ' ') : '–' }}</dd></div>
                            <div><dt>Epochy</dt><dd>{{ $last?->number ?? 0 }} / {{ $lastRun->epochs }}</dd></div>
                            <div><dt>Auta stojí na trati</dt><dd>{{ $lastRun->track->name }}</dd></div>
                        </dl>
                        <p class="home-actions">
                            <a class="button" href="{{ route('runs.show', $lastRun) }}">Pokračovat v tréninku</a>
                            <a href="{{ route('tracks.index') }}">Vybrat jinou trať</a>
                        </p>
                    @else
                        <p class="home-actions">
                            <a class="button" href="{{ route('tracks.index') }}">Vybrat trať</a>
                            <a href="{{ route('tracks.create') }}">Nakreslit vlastní</a>
                        </p>
                    @endif
                @else
                    <p class="home-actions">
                        <a class="button" href="{{ route('register') }}">Vytvořit účet</a>
                        <a href="{{ route('login') }}">Už mám účet</a>
                    </p>
                @endauth
            </div>

            <figure class="stage-demo">
                <div class="stage-picture">
                    <canvas data-demo aria-label="Ukázka: náhodná auta a předtrénované auto na lehké trati"></canvas>
                </div>
                <figcaption>
                    <div class="plate">
                        <p class="stage-plate-text">Generace 1 proti generaci {{ $demo['generation'] }}</p>
                        <p class="kicker">Ukázka · trať Lehká</p>
                    </div>
                    <div class="legend">
                        <span class="legend-item"><span class="key key-random"></span>{{ count($demo['cars']) - 1 }} aut s náhodnou sítí z 1. generace</span>
                        <span class="legend-item"><span class="key key-best"></span>předtrénované auto z {{ $demo['generation'] }}. generace</span>
                    </div>
                </figcaption>
            </figure>
        </div>
    </section>

    <section class="howto" aria-labelledby="howto-title">
        <h2 id="howto-title">Jak na to</h2>
        <ol>
            <li>
                <span class="lab-num">1</span>
                <h3>Vyber trať</h3>
                <p>Čtyři připravené, nebo vlastní: stačí nakreslit jednu čáru a silnice, start i cíl se doplní.</p>
                <a href="{{ route('tracks.index') }}">Tratě</a>
            </li>
            <li>
                <span class="lab-num">2</span>
                <h3>Sestav auta</h3>
                <p>Kolik jich pojede, jak velký mají mozek, jak se učí a za co dostanou body. Všechno má výchozí hodnoty.</p>
                @auth <a href="{{ route('runs.index') }}">Moje tréninky</a> @endauth
            </li>
            <li>
                <span class="lab-num">3</span>
                <h3>Trénuj a sbírej skóre</h3>
                <p>Máš rozpočet epoch a utrácíš ho na tratích podle sebe. Skóre je průměr ze všech připravených tratí, takže naučit se jednu nazpaměť nestačí.</p>
            </li>
        </ol>
    </section>

    @if ($presets->isNotEmpty())
        <section class="track-section home-tracks">
            <h2>Čtyři tratě, čtyři rekordy</h2>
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
