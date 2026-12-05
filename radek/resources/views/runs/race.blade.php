@extends('layouts.app')

@section('title', 'Závod proti AI')

@section('content')
    <p class="back"><a href="{{ route('runs.show', $run) }}">Trénink #{{ $run->id }}</a></p>
    <div class="run-head">
        <h1>Závod proti AI</h1>
        <p class="run-sub">{{ $run->track->name }}{{ $data['opponent'] ? ' · soupeř z generace '.$data['opponent']['generation'] : '' }}</p>
    </div>

    @if (!$data['opponent'])
        <p class="empty">Nejdřív natrénuj aspoň jednu generaci, abys měl soupeře.</p>
    @else
        <p class="empty race-small">Závod potřebuje klávesnici a obrazovku širokou alespoň 1024 px.</p>
        <section class="race-desktop" data-race aria-label="Závod">
            <div class="track-panel race-track">
                <canvas data-race-canvas tabindex="0" aria-label="Závodní trať" aria-describedby="race-controls"></canvas>
                <div class="race-lights" data-race-lights hidden aria-hidden="true">
                    <span></span><span></span><span></span>
                </div>
            </div>
            <div class="readout race-readout">
                <div><b data-player>–</b><span>Ty · kroky</span></div>
                <div class="readout-best"><b data-opponent>–</b><span>AI · kroky</span></div>
            </div>
            <div class="head-actions race-actions">
                <button class="button" type="button" data-race-play>Start</button>
                <button class="ghost-button" type="button" data-race-reset disabled>Restart</button>
            </div>
            <p class="hint" id="race-controls">Šipky ← a → zatáčí, ↑ přidává plyn, ↓ brzdí. Escape pozastaví závod. Čas se do žebříčku neukládá.</p>
            <p class="hint race-result" data-race-result role="status"></p>
        </section>

        <script type="application/json" id="race-data">@json($data)</script>
        <script type="module" src="{{ asset('js/race.js') }}"></script>
    @endif
@endsection
