@extends('layouts.app')

@section('title', 'Nový trénink')

@section('content')
    <p class="back"><a href="{{ route('tracks.show', $track) }}">{{ $track->name }}</a></p>
    <h1>Nový trénink</h1>
    <p class="lead lab-lead">
        Sestav auta a jejich učení. Všechno má rozumné výchozí hodnoty, takže stačí zmáčknout Založit trénink.
        Co změníš, to hned uvidíš vpravo.
    </p>

    {{-- The default recipe's result in the experiment, and how a result is printed. --}}
    @php($base = $results->baseline())
    @php($points = fn (array $variant) => \App\Support\LabResults::points($variant['score']))

    <div class="lab">
        <form method="POST" action="{{ route('runs.store') }}" class="form lab-form" data-lab
              data-inputs="{{ $inputs }}" data-outputs="{{ $outputs }}">
            @csrf
            <input type="hidden" name="track_id" value="{{ $track->id }}">
            @error('track_id') <p class="error">{{ $message }}</p> @enderror

            @if ($base)
                <p class="lab-legend">
                    <b>{{ $points($base) }}</b>
                    <span>
                        Číslo u volby je průměrné celkové skóre z pokusu: {{ $results->setup['seeds'] }} tréninků s různým seedem,
                        {{ $results->setup['cars'] }} aut, {{ $results->setup['epochs_per_track'] }} epoch na trati Lehká a pak
                        {{ $results->setup['epochs_per_track'] }} na trati Kaňon. Proti výchozímu nastavení se vždy změnila jen ta jedna volba.
                        Výchozí nastavení dalo podle seedu {{ \App\Support\LabResults::points($base['min']) }} až
                        {{ \App\Support\LabResults::points($base['max']) }} bodu, takže rozdíl pár bodů bývá náhoda.
                        Šipka ▲ nebo ▼ znamená, že na stejných seedech byla volba lepší nebo horší víc, než vysvětlí náhoda.
                    </span>
                </p>
            @endif

            <section class="lab-step" aria-labelledby="lab-cars">
                <h2 id="lab-cars"><span class="lab-num">1</span>Auta</h2>
                <p class="lab-what">Populace: kolik aut jede v každé generaci a kolik epoch smí trénink celkem mít.</p>

                <label for="population_size">Počet aut v generaci (10–1000)</label>
                <input id="population_size" name="population_size" type="number" min="10" max="1000" required
                       value="{{ old('population_size', $defaults['population_size']) }}">
                <div class="presets" data-presets="population_size" aria-label="Rychlá volba počtu aut">
                    @foreach ([30, 100, 300, 1000] as $count)
                        <button class="ghost-button" type="button" data-value="{{ $count }}">{{ $count }}</button>
                    @endforeach
                </div>
                <p class="hint">Víc aut prozkoumá víc možností najednou, ale každá epocha se počítá déle.</p>
                @error('population_size') <p class="error">{{ $message }}</p> @enderror

                <label for="epochs">Rozpočet epoch (10–1000)</label>
                <input id="epochs" name="epochs" type="number" min="10" max="1000" required value="{{ old('epochs', $defaults['epochs']) }}">
                <div class="presets" data-presets="epochs" aria-label="Rychlá volba rozpočtu">
                    @foreach ([30, 60, 100, 200] as $count)
                        <button class="ghost-button" type="button" data-value="{{ $count }}">{{ $count }}</button>
                    @endforeach
                </div>
                <p class="hint">
                    Epocha je jedna generace: všechna auta projedou trať a z nejlepších vznikne další generace.
                    Epochy pak utrácíš na tratích, které si vybereš. Začínáš na trati {{ $track->name }}.
                </p>
                @error('epochs') <p class="error">{{ $message }}</p> @enderror

                <label for="name">Název (nepovinné)</label>
                <input id="name" name="name" type="text" maxlength="60" value="{{ old('name') }}">
                @error('name') <p class="error">{{ $message }}</p> @enderror
            </section>

            <section class="lab-step" aria-labelledby="lab-brain">
                <h2 id="lab-brain"><span class="lab-num">2</span>Mozek</h2>
                <p class="lab-what">Model: neuronová síť každého auta. Z pěti senzorů, rychlosti, přilnavosti povrchu a sklonu cesty počítá zatáčení a plyn.</p>

                <label for="hidden_size">Neuronů ve skryté vrstvě (4–10)</label>
                <input id="hidden_size" name="hidden_size" type="number" min="4" max="10" required
                       value="{{ old('hidden_size', $defaults['hidden_size']) }}">
                <p class="hint">Víc neuronů zvládne složitější jízdu, ale evoluce pak hledá mezi víc čísly.</p>
                @error('hidden_size') <p class="error">{{ $message }}</p> @enderror

                <p class="lab-label" id="activation-label">Aktivační funkce skryté vrstvy</p>
                <div class="choices" role="radiogroup" aria-labelledby="activation-label">
                    @foreach ($lab['activation'] as $value => [$name, $what])
                        <label class="choice">
                            <input type="radio" name="activation" value="{{ $value }}" @checked(old('activation', $defaults['activation']) === $value)>
                            <b>{{ $name }}</b><span>{{ $what }}</span>
                            @include('runs._choice-score', ['measured' => $results->for('activation', $value)])
                        </label>
                    @endforeach
                </div>
                <p class="hint">Co neuron udělá se součtem svých vstupů. Bez ní by celá síť byla jedna přímka.</p>
                @error('activation') <p class="error">{{ $message }}</p> @enderror

                <label for="parent_run_id">Začít z</label>
                <select id="parent_run_id" name="parent_run_id">
                    <option value="">Náhodných vah (od nuly)</option>
                    @foreach ($sources as $source)
                        @php($last = $source->latestGeneration)
                        <option value="{{ $source->id }}" @selected((string) old('parent_run_id', $starterId) === (string) $source->id)>
                            {{ $source->label() }}, {{ $last->number }}. generace{{ $last->best_time ? ', čas '.\App\Support\LapTime::format($last->best_time) : '' }}
                        </option>
                    @endforeach
                </select>
                <p class="hint">Přenos (transfer learning): první generace jsou zmutované kopie nejlepšího auta vybraného tréninku. Velikost skryté vrstvy a aktivace se pak převezmou z něj.</p>
                @error('parent_run_id') <p class="error">{{ $message }}</p> @enderror
            </section>

            <section class="lab-step" aria-labelledby="lab-learning">
                <h2 id="lab-learning"><span class="lab-num">3</span>Učení</h2>
                <p class="lab-what">
                    Optimalizátor: jak z jedné generace vznikne další. Tyhle sítě se neučí gradientem jako u Adamu nebo SGD,
                    ale evolucí: lepší auta mají víc potomků.
                </p>

                <p class="lab-label" id="optimizer-label">Optimalizátor</p>
                <div class="choices is-wide" role="radiogroup" aria-labelledby="optimizer-label">
                    @foreach ($lab['optimizer'] as $value => [$name, $what])
                        <label class="choice">
                            <input type="radio" name="optimizer" value="{{ $value }}" @checked(old('optimizer', $defaults['optimizer']) === $value)>
                            <b>{{ $name }}</b><span>{{ $what }}</span>
                            @include('runs._choice-score', ['measured' => $results->for('optimizer', $value)])
                        </label>
                    @endforeach
                </div>
                @error('optimizer') <p class="error">{{ $message }}</p> @enderror

                {{-- lab.js shows a block only for the optimizers named in data-for. --}}
                <div class="lab-fields" data-for="genetic">
                    <label for="tournament_size">Výběr rodičů: velikost turnaje (2–10)</label>
                    <input id="tournament_size" name="tournament_size" type="number" min="2" max="10" required
                           value="{{ old('tournament_size', $defaults['tournament_size']) }}">
                    <p class="hint">
                        Z tolika náhodných aut se rodičem stane to nejlepší. Větší turnaj znamená silnější tlak na vítěze a menší pestrost.
                        @if ($base && $measured = $results->for('tournament_size', 7))
                            V pokusu: turnaj 3 dal {{ $points($base) }} bodu, turnaj 7 {{ $points($measured) }}@include('runs._verdict').
                        @endif
                    </p>
                    @error('tournament_size') <p class="error">{{ $message }}</p> @enderror

                    <p class="lab-label" id="crossover-label">Křížení</p>
                    <div class="choices" role="radiogroup" aria-labelledby="crossover-label">
                        @foreach ($lab['crossover'] as $value => [$name, $what])
                            <label class="choice">
                                <input type="radio" name="crossover" value="{{ $value }}" @checked(old('crossover', $defaults['crossover']) === $value)>
                                <b>{{ $name }}</b><span>{{ $what }}</span>
                                @include('runs._choice-score', ['measured' => $results->for('crossover', $value)])
                            </label>
                        @endforeach
                    </div>
                    @error('crossover') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div class="lab-fields" data-for="genetic strategy">
                    <div class="lab-row">
                        <div>
                            <label for="mutation_rate">Pravděpodobnost mutace</label>
                            <input id="mutation_rate" name="mutation_rate" type="number" min="0.01" max="0.5" step="0.01" required
                                   value="{{ old('mutation_rate', $defaults['mutation_rate']) }}">
                        </div>
                        <div>
                            <label for="mutation_strength">Síla mutace</label>
                            <input id="mutation_strength" name="mutation_strength" type="number" min="0.05" max="2" step="0.05" required
                                   value="{{ old('mutation_strength', $defaults['mutation_strength']) }}">
                        </div>
                        <div>
                            <label for="mutation_decay">Útlum mutace</label>
                            <input id="mutation_decay" name="mutation_decay" type="number" min="0.9" max="1" step="0.01" required
                                   value="{{ old('mutation_decay', $defaults['mutation_decay']) }}">
                        </div>
                    </div>
                    <p class="hint">
                        Pravděpodobnost (0,01–0,5): jaká část vah se u nového auta změní. Síla (0,05–2): o kolik, obdoba learning rate.
                        Útlum (0,9–1): tímhle číslem se síla násobí po každé generaci, obdoba learning-rate schedule; 1 znamená bez útlumu.
                        @if ($base && $measured = $results->for('mutation_decay', 0.97))
                            V pokusu: bez útlumu {{ $points($base) }} bodu, s útlumem 0,97 {{ $points($measured) }}@include('runs._verdict').
                        @endif
                    </p>
                    @error('mutation_rate') <p class="error">{{ $message }}</p> @enderror
                    @error('mutation_strength') <p class="error">{{ $message }}</p> @enderror
                    @error('mutation_decay') <p class="error">{{ $message }}</p> @enderror
                </div>

                <label for="elite_count">Elity (0–10)</label>
                <input id="elite_count" name="elite_count" type="number" min="0" max="10" required value="{{ old('elite_count', $defaults['elite_count']) }}">
                <p class="hint">
                    Tolik nejlepších aut postoupí do další generace beze změny, aby se dobré řešení neztratilo.
                    @if ($base && $measured = $results->for('elite_count', 0))
                        V pokusu: dvě elity daly {{ $points($base) }} bodu, žádná elita {{ $points($measured) }}@include('runs._verdict').
                    @endif
                </p>
                @error('elite_count') <p class="error">{{ $message }}</p> @enderror
            </section>

            <section class="lab-step" aria-labelledby="lab-score">
                <h2 id="lab-score"><span class="lab-num">4</span>Skóre</h2>
                <p class="lab-what">Za co jsou auta odměněna. Je to obdoba loss funkce, jen obráceně: loss se snižuje, skóre se zvyšuje.</p>

                <div class="choices is-wide" role="radiogroup" aria-labelledby="lab-score">
                    @foreach ($lab['scoring'] as $value => [$name, $what])
                        <label class="choice">
                            <input type="radio" name="scoring" value="{{ $value }}" @checked(old('scoring', $defaults['scoring']) === $value)>
                            <b>{{ $name }}</b><span>{{ $what }}</span>
                            @include('runs._choice-score', ['measured' => $results->for('scoring', $value)])
                        </label>
                    @endforeach
                </div>
                @error('scoring') <p class="error">{{ $message }}</p> @enderror

                <label for="seed">Seed (nepovinné)</label>
                <input id="seed" name="seed" type="number" min="0" max="2147483647" value="{{ old('seed') }}">
                <p class="hint">Stejný seed a stejné nastavení dají stejný trénink. Prázdné pole vybere náhodný.</p>
                @error('seed') <p class="error">{{ $message }}</p> @enderror
            </section>

            <button type="submit">Založit trénink</button>
        </form>

        <aside class="lab-aside" aria-label="Co jsi sestavil">
            <div class="lab-panel lab-panel-net">
                <h2>Síť jednoho auta</h2>
                <div data-net></div>
                <p class="hint" data-weights></p>
            </div>
            <div class="lab-panel lab-panel-curve">
                <h2 data-curve-title>Aktivační funkce</h2>
                <div data-curve></div>
            </div>
            <div class="lab-panel lab-panel-recipe">
                <h2>Rozpočet</h2>
                <p class="lab-recipe" data-recipe></p>
            </div>
            <div class="lab-panel lab-track">
                <div class="setup-map ground-{{ $track->theme() }}">
                    <canvas data-track="{{ json_encode($track->forCanvas()) }}" aria-hidden="true"></canvas>
                </div>
                @if ($record)
                    <p class="hint">První trať: {{ $track->name }}. Poraz rekord {{ \App\Support\LapTime::format($record['steps']) }}, drží ho {{ $record['holder'] }}.</p>
                @else
                    <p class="hint">První trať: {{ $track->name }}. Buď první v cíli: zatím tu žádné auto nedojelo.</p>
                @endif
            </div>
        </aside>
    </div>

    <script type="module">
        import { drawPreviews } from '{{ asset('js/track.js') }}';
        import '{{ asset('js/lab.js') }}';
        drawPreviews();
    </script>
@endsection
