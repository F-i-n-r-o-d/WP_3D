@extends('layouts.app')

@section('title', 'Úvod')

@section('content')
    {{-- The stage runs from one window edge to the other: the demo drives on the same striped grass as a training. --}}
    <section class="stage">
        <div class="stage-in">
            <div class="stage-text">
                <h1>Natrénuj auta na trať, kterou nikdy neviděla</h1>
                <p class="lead">
                    Každé auto řídí malá neuronová síť. V kampani rozdělíš rozpočet generací mezi skutečné
                    okruhy, vybereš, jak se auta učí, a necháš je trénovat. Pak tři nejlepší vyjedou na
                    tratě, které nikdy neviděla. Teprve tam se ukáže, jestli se naučila řídit, nebo jen trať.
                </p>
                <p class="home-actions">
                    @auth
                        <a class="button" href="{{ route('campaign.page') }}">Hrát kampaň</a>
                        @if ($lastRun)
                            <a href="{{ route('runs.show', $lastRun) }}">Pokračovat v tréninku na trati {{ $lastRun->track->name }}</a>
                        @else
                            <a href="{{ route('tracks.index') }}">Volný trénink na jedné trati</a>
                        @endif
                    @else
                        <a class="button" href="{{ route('register') }}">Hrát kampaň</a>
                        <a href="{{ route('login') }}">Už mám účet</a>
                    @endauth
                </p>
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
                <h3>Naplánuj</h3>
                <p>Vyber až tři okruhy, rozděl mezi ně generace a auta a zvol metodu učení. Po zamčení plánu už nic nezměníš.</p>
            </li>
            <li>
                <span class="lab-num">2</span>
                <h3>Nech je trénovat</h3>
                <p>Generace se jedou v pozadí. Mezitím se díváš na záznamy ze začátku, půlky a konce tréninku.</p>
            </li>
            <li>
                <span class="lab-num">3</span>
                <h3>Test na neznámých tratích</h3>
                <p>Tři nejlepší auta vyjedou na okruhy, které nikdy neviděla. Závěrečnou jízdu si přehraješ, jak chceš.</p>
            </li>
        </ol>
        <p class="home-actions"><a class="button" href="{{ route(auth()->check() ? 'campaign.page' : 'register') }}">Začít kampaň</a></p>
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
