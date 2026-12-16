@extends('layouts.app')

@section('title', 'Závod proti AI')

@section('content')
    <p class="back"><a href="{{ route('runs.show', $run) }}">{{ $run->label() }}</a></p>
    <div class="page-head">
        <div>
            <h1>Závod proti AI</h1>
            <p class="kicker">Ty proti neuronové síti · trať {{ $track->name }}</p>
        </div>
        @if ($data['opponent'])
            <p class="page-sub">Soupeř: nejlepší auto {{ $data['opponent']['generation'] }}. generace</p>
        @endif
    </div>

    @if (!$data['opponent'])
        <p class="empty">Nejdřív natrénuj aspoň jednu generaci, abys měl soupeře.</p>
    @else
        <p class="empty race-small">Závod potřebuje klávesnici a obrazovku širokou alespoň 1024 px.</p>
        <section class="race-desktop" data-race aria-label="Závod">
            <div class="race-track">
                <canvas data-race-canvas tabindex="0" aria-label="Závodní trať" aria-describedby="race-controls"></canvas>
                <div class="race-lights" data-race-lights hidden aria-hidden="true">
                    <span></span><span></span><span></span>
                </div>
            </div>
            <div class="duel">
                <div class="duel-car is-me"><span>Ty</span><b data-player>–</b></div>
                <div class="duel-car is-ai"><span>AI</span><b data-opponent>–</b></div>
                <div class="duel-actions">
                    <button class="button" type="button" data-race-play>Start</button>
                    <button class="ghost-button" type="button" data-race-reset disabled>Restart</button>
                </div>
            </div>
            <p class="race-result" data-race-result role="status"></p>
            <p class="hint" id="race-controls">Šipky ← a → zatáčí, ↑ přidává plyn, ↓ brzdí. Escape pozastaví závod. Když dojedeš do cíle, server tvoje kolo zopakuje a ověřený čas zapíše do žebříčku řidičů.</p>
        </section>

        <script type="application/json" id="race-data">@json($data)</script>
        <script type="module" src="{{ asset('js/race.js') }}"></script>
    @endif
@endsection
