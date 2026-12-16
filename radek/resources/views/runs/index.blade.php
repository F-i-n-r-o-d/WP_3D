@extends('layouts.app')

@section('title', 'Moje tréninky')

@section('content')
    <div class="page-head">
        <h1>Moje tréninky</h1>
        <a class="button" href="{{ route('tracks.index') }}">Vybrat trať</a>
    </div>

    @if ($runs->isEmpty())
        <p class="empty">Zatím nemáš žádný trénink. <a href="{{ route('tracks.index') }}">Vyber trať a začni trénovat.</a></p>
    @else
        <ol class="run-list has-maps" aria-label="Moje tréninky">
            @foreach ($runs as $run)
                @include('runs._row', ['showTrack' => true])
            @endforeach
        </ol>

        {{ $runs->links('partials.pager') }}

        {{-- Each track once, however many runs use it; the rows point to it by id. --}}
        @foreach ($runs->pluck('track')->unique('id') as $track)
            <script type="application/json" data-track-json="{{ $track->id }}">@json($track->forCanvas())</script>
        @endforeach
        <script type="module">
            import { drawPreviews } from '{{ asset('js/track.js') }}';
            drawPreviews();
        </script>
    @endif
@endsection
