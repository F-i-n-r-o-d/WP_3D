@extends('layouts.app')

@section('title', $track->exists ? 'Úprava tratě' : 'Nová trať')

@section('content')
    <p class="back"><a href="{{ $track->exists ? route('tracks.show', $track) : route('tracks.index') }}">{{ $track->exists ? $track->name : 'Tratě' }}</a></p>
    <h1>{{ $track->exists ? 'Úprava tratě' : 'Nová trať' }}</h1>

    <p class="editor-phone">Editor je pro počítač s myší. Na telefonu si tratě můžeš prohlížet a trénovat.</p>

    <form method="POST" action="{{ $track->exists ? route('tracks.update', $track) : route('tracks.store') }}" class="editor" data-editor>
        @csrf
        @if ($track->exists)
            @method('PUT')
        @endif
        {{-- Filled by editor.js right before the form is sent. --}}
        <input type="hidden" name="cells" value="{{ old('cells', $track->cells) }}" data-cells>
        <input type="hidden" name="start_x" value="{{ old('start_x', $track->start_x) }}" data-start-x>
        <input type="hidden" name="start_y" value="{{ old('start_y', $track->start_y) }}" data-start-y>
        <input type="hidden" name="start_angle" value="{{ old('start_angle', $track->start_angle) }}" data-start-angle>

        <aside class="editor-tools">
            <fieldset class="tool-list">
                <legend>Nástroj</legend>
                @foreach ([
                    ['#', 'Silnice', 'road'], ['m', 'Bláto', 'mud'], ['i', 'Led', 'ice'], ['w', 'Voda', 'water'],
                    ['b', 'Most', 'bridge'], ['F', 'Cíl', 'finish'], ['.', 'Tráva (guma)', 'grass'], ['start', 'Start', 'start'],
                ] as $i => [$value, $label, $class])
                    <label class="tool">
                        <input type="radio" name="tool" value="{{ $value }}" @checked($i === 0) form="none">
                        <span class="swatch swatch-{{ $class }}"></span>
                        <span>{{ $label }}</span>
                        <kbd>{{ $i + 1 }}</kbd>
                    </label>
                @endforeach
            </fieldset>
            <p class="hint" data-tool-hint>Táhni myší, štětec se přichytí k mřížce.</p>

            <label class="brush">
                <span>Štětec <b data-brush-value>4</b></span>
                <input type="range" min="1" max="8" value="4" data-brush form="none" aria-label="Velikost štětce">
            </label>

            <div class="editor-actions">
                <button type="button" class="ghost-button" data-undo>Zpět</button>
                <button type="button" class="ghost-button" data-clear>Vymazat vše</button>
            </div>
        </aside>

        <div class="editor-main">
            <div class="track-panel editor-canvas">
                <canvas data-canvas aria-label="Plátno editoru tratě"></canvas>
            </div>

            @if ($errors->any())
                <div class="form-errors" role="alert">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <div class="editor-save">
                <label class="editor-name">
                    <span>Název</span>
                    <input type="text" name="name" value="{{ old('name', $track->name) }}" required maxlength="60">
                </label>
                <label class="checkbox">
                    <input type="hidden" name="is_public" value="0">
                    <input type="checkbox" name="is_public" value="1" @checked(old('is_public', $track->is_public))>
                    Veřejná (uvidí ji ostatní)
                </label>
                <button type="submit" class="button">Uložit trať</button>
            </div>
        </div>
    </form>

    <script type="module" src="{{ asset('js/editor.js') }}"></script>
@endsection
