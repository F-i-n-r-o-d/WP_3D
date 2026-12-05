@extends('layouts.app')

@section('title', $track->name)

@section('content')
    <p class="back"><a href="{{ route('tracks.show', $track) }}">{{ $track->name }}</a></p>

    <div class="run-head">
        <h1>{{ $track->name }}</h1>
        <p class="run-sub">
            Trénink #{{ $run->id }}, {{ $run->population_size }} aut{{ $run->parent ? ', začíná z: '.$run->parent->label() : '' }}
        </p>
        <a class="ghost-button race-link" href="{{ route('runs.race', $run) }}">Závod proti AI</a>
    </div>

    <div class="run-layout" data-run>
        <section class="tower" aria-label="Pořadí aut">
            <h2><span>Pořadí</span><span data-gen-short></span></h2>
            <ol data-tower></ol>
        </section>

        <div class="run-main">
            <div class="track-panel">
                <canvas data-canvas aria-label="Přehrávání jízdy generace"></canvas>
                <p class="track-empty" data-empty hidden>Zatím žádná generace. Pusť první trénink.</p>
            </div>

            <div class="readout">
                <div><b data-gen>–</b><span>generace</span></div>
                <div><b data-finished>–</b><span>v cíli</span></div>
                <div class="readout-best"><b data-time>–</b><span>nejlepší čas</span></div>
                <div><b data-avg>–</b><span>průměrné skóre</span></div>
            </div>

            <div class="run-controls">
                <div class="scrub">
                    <svg class="chart" data-chart viewBox="0 0 300 64" preserveAspectRatio="none" aria-hidden="true"></svg>
                    <input type="range" min="1" max="1" value="1" data-slider aria-label="Generace">
                    <p class="hint">Sloupce: kolik aut v generaci dojelo do cíle.</p>
                </div>

                <form class="train" data-train>
                    <input type="number" name="count" min="1" max="10" value="10" aria-label="Počet generací">
                    <button type="submit">Trénuj</button>
                </form>
            </div>
            <p class="hint" data-status role="status"></p>

            <section class="track-section" aria-labelledby="score-heading">
                <h2 id="score-heading">Skóre podle generace</h2>
                @if ($candidateRuns->isNotEmpty())
                    <form class="form score-compare" method="GET" action="{{ route('runs.show', $run) }}">
                        <label for="compare">Porovnat s tréninkem na této trati</label>
                        <select id="compare" name="compare" required>
                            <option value="" @selected($comparison === null)>Vyber trénink</option>
                            @foreach ($candidateRuns as $candidate)
                                <option value="{{ $candidate->id }}" @selected($comparison?->id === $candidate->id)>Trénink #{{ $candidate->id }}</option>
                            @endforeach
                        </select>
                        <button class="ghost-button" type="submit">Zobrazit</button>
                    </form>
                @endif
                @if ($comparison)
                    <p class="back"><a href="{{ route('runs.show', $run) }}">Zrušit porovnání</a></p>
                @endif
                <p class="empty" data-score-empty hidden>Zatím není co vykreslit. Pusť trénink.</p>
                <div class="score-plot" data-score-plot hidden>
                    <svg data-score-chart viewBox="0 0 360 156" role="img" aria-labelledby="score-title"></svg>
                    <p class="hint score-key">
                        <span class="score-primary">Trénink #{{ $run->id }}</span>
                        @if ($comparison)
                            <span class="score-secondary">Trénink #{{ $comparison->id }}</span>
                        @endif
                        <span>Plná čára: nejlepší · přerušovaná: průměr</span>
                    </p>
                </div>
            </section>

            <p class="run-params">
                {{ $run->hidden_size }} skrytých neuronů,
                mutace {{ str_replace('.', ',', $run->mutation_rate * 100) }} % o {{ str_replace('.', ',', $run->mutation_strength) }},
                seed {{ $run->seed }}
            </p>
        </div>
    </div>

    <script type="application/json" id="run-data">@json($data)</script>
    <script type="module" src="{{ asset('js/run.js') }}"></script>
@endsection
