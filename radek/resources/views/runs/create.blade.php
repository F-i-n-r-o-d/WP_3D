@extends('layouts.app')

@section('title', 'Nový trénink')

@section('content')
    <p class="back"><a href="{{ route('tracks.show', $track) }}">{{ $track->name }}</a></p>
    <h1>Nový trénink</h1>

    <form method="POST" action="{{ route('runs.store') }}" class="form form-wide">
        @csrf
        <input type="hidden" name="track_id" value="{{ $track->id }}">

        <label for="parent_run_id">Začít z</label>
        <select id="parent_run_id" name="parent_run_id">
            <option value="">Náhodných vah (od nuly)</option>
            @foreach ($sources as $source)
                @php($last = $source->latestGeneration)
                <option value="{{ $source->id }}" @selected((string) old('parent_run_id', $starterId) === (string) $source->id)>
                    {{ $source->label() }}, {{ $last->number }}. generace{{ $last->best_time ? ', čas '.$last->best_time.' kroků' : '' }}
                </option>
            @endforeach
        </select>
        <p class="hint">Přenos: první generace jsou zmutované kopie nejlepšího auta vybraného tréninku, i z jiné trati. Velikost skryté vrstvy se pak převezme z něj.</p>
        @error('parent_run_id') <p class="error">{{ $message }}</p> @enderror

        <label for="population_size">Počet aut v generaci (10–50)</label>
        <input id="population_size" name="population_size" type="number" min="10" max="50" required
               value="{{ old('population_size', $defaults['population_size']) }}">
        <p class="hint">Víc aut najde dobrou jízdu dřív, ale generace se počítá déle.</p>
        @error('population_size') <p class="error">{{ $message }}</p> @enderror

        <label for="hidden_size">Neuronů ve skryté vrstvě (4–10)</label>
        <input id="hidden_size" name="hidden_size" type="number" min="4" max="10" required
               value="{{ old('hidden_size', $defaults['hidden_size']) }}">
        <p class="hint">Síť má 6 vstupů (5 senzorů a rychlost) a 2 výstupy (zatáčení a plyn).</p>
        @error('hidden_size') <p class="error">{{ $message }}</p> @enderror

        <label for="mutation_rate">Pravděpodobnost mutace (0,01–0,5)</label>
        <input id="mutation_rate" name="mutation_rate" type="number" min="0.01" max="0.5" step="0.01" required
               value="{{ old('mutation_rate', $defaults['mutation_rate']) }}">
        <p class="hint">Jaká část vah se u nového auta náhodně změní.</p>
        @error('mutation_rate') <p class="error">{{ $message }}</p> @enderror

        <label for="mutation_strength">Síla mutace (0,05–2)</label>
        <input id="mutation_strength" name="mutation_strength" type="number" min="0.05" max="2" step="0.05" required
               value="{{ old('mutation_strength', $defaults['mutation_strength']) }}">
        <p class="hint">O kolik se změněná váha posune.</p>
        @error('mutation_strength') <p class="error">{{ $message }}</p> @enderror

        <label for="seed">Seed (nepovinné)</label>
        <input id="seed" name="seed" type="number" min="0" max="2147483647" value="{{ old('seed') }}">
        <p class="hint">Stejný seed a stejné nastavení dají stejný trénink. Prázdné pole vybere náhodný.</p>
        @error('seed') <p class="error">{{ $message }}</p> @enderror
        @error('track_id') <p class="error">{{ $message }}</p> @enderror

        <button type="submit">Založit trénink</button>
    </form>
@endsection
