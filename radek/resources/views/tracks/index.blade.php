@extends('layouts.app')

@section('title', 'Tratě')

@section('content')
    <div class="page-head">
        <h1>Tratě</h1>
    </div>

    @auth
        {{-- The way to an own track is the first thing on the page: one drawn line becomes a road. --}}
        <section class="draw">
            <div class="draw-text">
                <h2>Nakresli vlastní trať</h2>
                <p>Stačí jedna čára. Silnici, start a cíl doplníme za tebe, bláto nebo led přidáš potom.</p>
                <a class="button" href="{{ route('tracks.create') }}">Nakreslit trať</a>
            </div>
            <svg class="draw-art" viewBox="0 0 560 190" aria-hidden="true">
                @php($line = 'M24,128 C80,24 150,20 204,92 S300,176 368,96 S452,18 536,70')
                <path class="draw-kerb" d="{{ $line }}" pathLength="100"/>
                <path class="draw-road" d="{{ $line }}" pathLength="100"/>
                <path class="draw-line" d="{{ $line }}"/>
                <circle class="draw-pen" cx="536" cy="70" r="7"/>
            </svg>
        </section>
    @endauth

    @if ($circuits->isNotEmpty())
        <section class="track-section" id="okruhy">
            <h2>Skutečné okruhy</h2>
            <p class="empty section-lead">Tratě podle reálných závodních okruhů. Na nich běží <a href="{{ route('campaign.page') }}">kampaň</a>, natrénovat tu jde i každý zvlášť.</p>
            <ul class="track-grid">
                @foreach ($circuits as $track)
                    @include('tracks._tile')
                @endforeach
            </ul>
        </section>
    @endif

    <section class="track-section">
        <h2>Tréninkové</h2>
        <ul class="track-grid">
            @foreach ($presets as $track)
                @include('tracks._tile')
            @endforeach
        </ul>
    </section>

    @auth
        <section class="track-section">
            <h2>Moje tratě</h2>
            @if ($mine->isEmpty())
                <p class="empty">Zatím nemáš žádnou vlastní trať. <a href="{{ route('tracks.create') }}">Nakresli první.</a></p>
            @else
                <ul class="track-grid">
                    @foreach ($mine as $track)
                        @include('tracks._tile')
                    @endforeach
                </ul>
            @endif
        </section>
    @endauth

    @if ($public->isNotEmpty())
        <section class="track-section" id="verejne">
            <h2>Veřejné tratě</h2>
            <ul class="track-grid">
                @foreach ($public as $track)
                    @include('tracks._tile')
                @endforeach
            </ul>
            {{ $public->fragment('verejne')->links('partials.pager') }}
        </section>
    @endif

    <script type="module">
        import { drawPreviews } from '{{ asset('js/track.js') }}';
        drawPreviews();
    </script>
@endsection
