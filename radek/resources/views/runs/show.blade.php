@extends('layouts.app')

@section('title', $track->name)

@push('head')
    <link rel="stylesheet" href="{{ asset('css/run.css') }}">
    @include('partials.three')
@endpush

@section('content')
    <div class="cast" data-run>
        <header class="cast-head">
            <div>
                <h1>
                    @if ($record === null)
                        Dojede {{ $run->population_size }} neuronových aut do cíle trati {{ $track->name }}?
                    @elseif ($record['run'] === $run->id)
                        Rekord trati {{ $track->name }} drží tento trénink. Zlepší ho?
                    @else
                        Porazí {{ $run->population_size }} neuronových aut rekord trati {{ $track->name }}?
                    @endif
                </h1>
                <p class="cast-sub">
                    Trať <a href="{{ route('tracks.show', $track) }}">{{ $track->name }}</a>
                    · {{ $run->name ?? 'Trénink #'.$run->id }}
                    @if ($track->id !== $run->track_id)
                        · auta teď stojí na trati <a href="{{ route('runs.show', $run) }}">{{ $run->track->name }}</a>
                    @endif
                </p>
            </div>
            <dl class="counters">
                <div><dt>Epocha</dt><dd><span data-count-gen>–</span><small data-count-of></small></dd></div>
                <div><dt>Jízd celkem</dt><dd data-count-drives>0</dd></div>
                <div><dt>Celkové skóre</dt><dd data-count-score>–</dd></div>
            </dl>
        </header>

        <div class="cast-screen">
            <div class="picture">
                <canvas data-canvas aria-label="Přehrávání jízdy generace"></canvas>
                <div class="stage3d" data-stage3d hidden></div>

                <section class="tower" aria-label="Pořadí aut">
                    <h2><span>{{ $track->name }}</span><span data-gen-short></span></h2>
                    <ol data-tower></ol>
                    <p class="tower-more" data-tower-more hidden></p>
                </section>

                <div class="bug">
                    <span class="bug-live" data-live hidden>Živě</span>
                    <span class="bug-replay" data-replay-bug>Záznam</span>
                    <span class="bug-gen"><b data-bug-gen>G–</b><small data-bug-of></small></span>
                    <span class="view-switch" role="group" aria-label="Zobrazení jízdy">
                        <button type="button" data-view="2d" aria-pressed="true">2D</button>
                        <button type="button" data-view="3d" aria-pressed="false">3D</button>
                    </span>
                </div>

                <div class="third" data-third hidden aria-hidden="true">
                    <span class="third-pos" data-third-pos>P1</span>
                    <span><span data-third-name></span><small>sledované auto</small></span>
                    <span class="third-alive"><span data-third-alive></span><small>na trati</small></span>
                    <span class="third-speed"><span data-third-speed>0</span><small>km/h</small></span>
                    <span class="third-gap" data-third-gap-box hidden>
                        <span data-third-gap></span><small data-third-gap-label>za duchem rekordu</small>
                    </span>
                </div>

                <div class="stinger" data-stinger aria-hidden="true"></div>
                <p class="picture-empty" data-empty hidden>Zatím žádná generace. Pusť první trénink.</p>
            </div>

            <div class="cam-bar" data-cams role="group" aria-label="Kamera" hidden></div>

            <aside class="brain" data-brain hidden aria-label="Neuronová síť sledovaného auta">
                <h2>Mozek <span data-brain-name></span> <small>{{ config('neuro.inputs') }} vstupů → {{ $run->hidden_size }} neuronů → řízení</small></h2>
                <canvas data-brain-canvas aria-hidden="true"></canvas>
                <dl class="brain-out">
                    <div><dt>Zatáčení</dt><dd data-steer>–</dd><span class="gauge"><i data-steer-gauge></i></span></div>
                    <div><dt>Plyn</dt><dd data-throttle>–</dd><span class="gauge is-bar" data-throttle-wrap><i data-throttle-gauge></i></span></div>
                </dl>
            </aside>
        </div>

        {{-- The control deck: the watched car against the ghost of the record, and the training control. --}}
        <div class="deck">
            <div class="chase">
                <div class="lap" data-lap role="img" aria-label="Poloha auta a ducha rekordu na kole" hidden>
                    <span class="lap-tag is-ghost" data-ghost-tag></span>
                    <div class="lap-rail"><i style="left: 33.33%"></i><i style="left: 66.66%"></i></div>
                    <div class="lap-done"></div>
                    <span class="lap-mark is-ghost"></span>
                    <span class="lap-mark is-car"></span>
                    <span class="lap-tag is-car" data-car-tag></span>
                </div>
                <p class="chase-none" data-chase-none hidden></p>
                {{-- The time to beat in one row: the record, this run's best lap here, and what is missing. --}}
                <dl class="clock">
                    <div class="is-record"><dt>Rekord trati</dt><dd data-count-record>{{ \App\Support\LapTime::format($record['steps'] ?? null) }}</dd></div>
                    <div><dt>Nejlepší čas</dt><dd data-count-best>–</dd></div>
                    <div class="clock-gap" data-gap-cell><dt data-gap-label>Na rekord chybí</dt><dd data-count-gap>–</dd></div>
                </dl>
            </div>

            <div class="train-box">
                <form class="train" data-train>
                    <label class="train-track">
                        <small>Kde trénovat</small>
                        <select name="track" aria-label="Trať, na které budou auta trénovat">
                            @foreach ($trainTracks as $choice)
                                <option value="{{ $choice->id }}" @selected($choice->id === $track->id)>{{ $choice->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="train-count">
                        <button type="button" data-step="-10" aria-label="Méně epoch">−</button>
                        <label>
                            <input type="number" name="count" min="1" max="100" value="20" inputmode="numeric" aria-label="Počet epoch">
                            <small>epoch</small>
                        </label>
                        <button type="button" data-step="10" aria-label="Více epoch">+</button>
                    </div>
                    <button type="submit" class="train-go">Trénovat</button>
                </form>
                <button class="ghost-button stop-button" type="button" data-stop hidden>Zastavit</button>
            </div>

            <div class="train-progress" data-progress hidden><span></span></div>
            <div class="deck-foot">
                @if ($queueStalled)
                    {{-- The job waits in the database queue, so no worker is picking it up: nothing trains until one runs. --}}
                    <p class="error">Trénink neběží. Fronta se nezpracovává – spusť composer dev nebo php artisan queue:work.</p>
                @endif
                {{-- One sentence that says what to do next; run.js picks it from the state of the run. --}}
                <p class="coach" data-coach></p>
                <p class="train-caption" data-status role="status"></p>
                <p class="train-caption" data-train-caption></p>
                <a class="race-link" data-race-link href="{{ route('runs.race', [$run, 'track' => $track->id]) }}">Závodit proti nejlepšímu autu</a>
            </div>
        </div>

        {{-- The score table: the best car of the newest generation on every preset track. --}}
        <section class="board" aria-labelledby="board-heading">
            <div class="board-head">
                <div>
                    <h2 id="board-heading">Celkové skóre <b data-board-score>–</b><small> / 100</small></h2>
                    <p class="road-sub">
                        Nejlepší auto poslední generace projede všechny předpřipravené tratě. Za každou získá až 100 bodů:
                        do 50 za ujetou část trati a dalších až 50 za rychlost v cíli. Celkové skóre je jejich průměr,
                        takže auta, která se naučila nazpaměť jednu trať, ho mají nízké.
                    </p>
                </div>
                <div class="board-line" data-board-line></div>
            </div>
            <div data-board></div>
        </section>

        <section class="road" aria-labelledby="road-heading">
            <h2 id="road-heading" data-road-title>Cesta k rekordu</h2>
            <p class="road-sub" data-road-sub></p>
            <div data-road></div>
            <input type="range" min="1" max="1" value="1" data-slider aria-label="Generace">
            <p class="hint" data-road-hint>Klikni do grafu nebo táhni posuvníkem a přehraje se vybraná generace.</p>
        </section>

        {{-- Studio: three views of how the cars learn; the buttons on the left switch between them. --}}
        <section class="studio" data-studio-root aria-labelledby="studio-heading">
            <div class="studio-rail">
                <h2 id="studio-heading">Studio</h2>
                <div class="studio-tabs" role="group" aria-label="Pohled do studia">
                    <button type="button" data-tab="breeding" aria-pressed="true">
                        <b>Šlechtění</b><small>Jak vzniklo nejlepší auto generace</small>
                    </button>
                    <button type="button" data-tab="family" aria-pressed="false">
                        <b>Rodokmen</b><small>Předci šampiona zpět do první generace</small>
                    </button>
                    <button type="button" data-tab="score" aria-pressed="false">
                        <b>Skóre</b><small>Jak se generace zlepšují, i když nikdo nedojede</small>
                    </button>
                </div>
            </div>

            <article class="segment" data-panel="breeding">
                <h3 data-breeding-title>Jak vzniklo nejlepší auto</h3>
                <div data-breeding-body><p>Po prvním tréninku tu uvidíš rodiče nejlepšího auta, jejich váhy a mutace.</p></div>
            </article>

            <article class="segment family" data-panel="family" hidden>
                <h3>Předci šampiona</h3>
                <p>Nejlepší auto vybrané generace a jeho předek v každé generaci před ní. Výš = lepší pořadí ve své generaci.</p>
                <div data-family-body><p>Rodokmen se ukáže po prvním tréninku.</p></div>
            </article>

            <article class="segment score" data-panel="score" hidden>
                <h3>Skóre podle generace</h3>
                <p>Skóre je vzdálenost po trati plus bonus za cíl. Roste i v generacích, kdy ještě žádné auto nedojelo.</p>
                @if ($candidateRuns->isNotEmpty())
                    <form class="score-compare" method="GET" action="{{ route('runs.show', $run) }}">
                        <label for="compare">Porovnat s tréninkem na této trati</label>
                        <select id="compare" name="compare" required>
                            <option value="" @selected($comparison === null)>Vyber trénink</option>
                            @foreach ($candidateRuns as $candidate)
                                <option value="{{ $candidate->id }}" @selected($comparison?->id === $candidate->id)>Trénink #{{ $candidate->id }}</option>
                            @endforeach
                        </select>
                        <button class="ghost-button" type="submit">Zobrazit</button>
                        @if ($comparison)
                            <a href="{{ route('runs.show', $run) }}">Zrušit porovnání</a>
                        @endif
                    </form>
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
            </article>
        </section>

        {{-- What this run was set up with in the lab; the values cannot change once it exists. --}}
        @php
            $czech = fn (float $number) => str_replace('.', ',', (string) $number);
            $lab = \App\Support\Lab::class;
        @endphp
        <section class="lab-card" aria-labelledby="lab-heading">
            <h2 id="lab-heading">Nastavení tréninku</h2>
            <dl class="lab-list">
                <div><dt>Populace</dt><dd>{{ $run->population_size }} aut</dd></div>
                <div><dt>Síť</dt><dd>{{ config('neuro.inputs') }} vstupů → {{ $run->hidden_size }} neuronů → {{ config('neuro.outputs') }} výstupy</dd></div>
                <div><dt>Aktivace</dt><dd>{{ $lab::name($lab::ACTIVATIONS, $run->activation) }}</dd></div>
                <div><dt>Optimalizátor</dt><dd>{{ $lab::name($lab::OPTIMIZERS, $run->optimizer) }}</dd></div>
                @if ($run->optimizer === 'genetic')
                    <div><dt>Výběr rodičů</dt><dd>turnaj {{ $run->tournament_size }} aut</dd></div>
                    <div><dt>Křížení</dt><dd>{{ $lab::name($lab::CROSSOVERS, $run->crossover) }}</dd></div>
                @endif
                @if ($run->optimizer !== 'random')
                    <div><dt>Mutace</dt><dd>{{ $czech($run->mutation_rate * 100) }} % vah o {{ $czech($run->mutation_strength) }}{{ $run->mutation_decay < 1 ? ', útlum ×'.$czech($run->mutation_decay) : '' }}</dd></div>
                @endif
                <div><dt>Elity</dt><dd>{{ $run->elite_count }}</dd></div>
                <div><dt>Skóre</dt><dd>{{ $lab::name($lab::SCORINGS, $run->scoring) }}</dd></div>
                <div><dt>Seed</dt><dd>{{ $run->seed }}</dd></div>
                @if ($run->parent)
                    <div><dt>Začíná z</dt><dd>{{ $run->parent->label() }}</dd></div>
                @endif
            </dl>
        </section>

        <footer class="cast-foot">
            <div class="head-actions">
                @can('update', $run)
                    <form class="rename-form" method="POST" action="{{ route('runs.update', $run) }}">
                        @csrf
                        @method('PATCH')
                        <label for="run-name" class="sr-only">Název tréninku</label>
                        <input id="run-name" type="text" name="name" maxlength="60" value="{{ old('name', $run->name) }}"
                               placeholder="Trénink #{{ $run->id }}">
                        <label class="budget-field">
                            <span>Rozpočet epoch</span>
                            <input type="number" name="epochs" min="{{ max(10, $run->lastGenerationNumber()) }}" max="1000"
                                   value="{{ old('epochs', $run->epochs) }}" inputmode="numeric">
                        </label>
                        <button type="submit" class="ghost-button">Uložit</button>
                        @error('epochs') <p class="error">{{ $message }}</p> @enderror
                    </form>
                @endcan
                @can('delete', $run)
                    <form method="POST" action="{{ route('runs.destroy', $run) }}"
                          onsubmit="return confirm('Smazat tento trénink i se všemi generacemi?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="ghost-button danger">Smazat trénink</button>
                    </form>
                @endcan
            </div>
        </footer>
    </div>

    <script type="application/json" id="run-data">@json($data)</script>
    <script type="module" src="{{ asset('js/run.js') }}"></script>
@endsection
