@extends('layouts.app')

@section('title', 'Tratě')

@section('content')
    <h1>Tratě</h1>

    <section class="track-section">
        <h2>Předpřipravené</h2>
        <ul class="track-grid">
            @foreach ($presets as $track)
                @include('tracks._tile')
            @endforeach
        </ul>
    </section>

    <section class="track-section">
        <h2>Moje tratě</h2>
        @if ($mine->isEmpty())
            <p class="empty">Zatím nemáš žádnou vlastní trať.</p>
        @else
            <ul class="track-grid">
                @foreach ($mine as $track)
                    @include('tracks._tile')
                @endforeach
            </ul>
        @endif
    </section>

    @if ($public->isNotEmpty())
        <section class="track-section">
            <h2>Veřejné tratě ostatních</h2>
            <ul class="track-grid">
                @foreach ($public as $track)
                    @include('tracks._tile')
                @endforeach
            </ul>
        </section>
    @endif

    <script type="module">
        import { drawPreviews } from '{{ asset('js/track.js') }}';
        drawPreviews();
    </script>
@endsection
