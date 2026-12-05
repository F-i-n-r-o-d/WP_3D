@extends('layouts.app')

@section('title', 'Tratě')

@section('content')
    <div class="page-head">
        <h1>Tratě</h1>
        @auth
            <a class="button" href="{{ route('tracks.create') }}">Nakreslit trať</a>
        @endauth
    </div>

    <section class="track-section">
        <h2>Předpřipravené</h2>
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
        <section class="track-section">
            <h2>Veřejné tratě</h2>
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
