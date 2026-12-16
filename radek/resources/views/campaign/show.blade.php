@extends('layouts.app')

@section('title', 'Kampaň')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/campaign.css') }}">
    @include('partials.three')
@endpush

@php
    $labels = [
        'starts' => ['scratch' => 'Od nuly', 'brain_1' => 'Mozek 1', 'brain_2' => 'Mozek 2', 'brain_3' => 'Mozek 3'],
        'methods' => ['genetic' => 'Genetika', 'strategy' => 'Ev. strategie', 'policy_gradient' => 'Posilování', 'random' => 'Náhoda'],
        'curves' => ['constant' => 'Stálá', 'decay' => 'Klesá', 'restarts' => 'Restarty'],
    ];
    $hints = [
        'starts' => 'Tři předtrénované mozky. Na co jsou dobré, se dozvíš až v testu.',
        'methods' => 'Genetika kříží dva rodiče, strategie posouvá jednoho, posilování se učí z odměn, náhoda jen zkouší.',
        'curves' => 'Jak silně se mutuje: pořád stejně, ze začátku hodně, nebo ve vlnách.',
    ];
    $titles = ['starts' => 'Start', 'methods' => 'Metoda', 'curves' => 'Křivka učení'];
@endphp

@section('content')
    {{-- The campaign: lock a plan, watch it train in the background, then see it on tracks it never saw. --}}
    <div class="campaign" data-campaign>
        <div class="page-head">
            <div>
                <h1>Kampaň</h1>
                <p class="kicker">{{ $data['rules']['generations'] }} generací · {{ $data['rules']['cars'] }} aut · až {{ $data['rules']['maxTracks'] }} tréninkové tratě · test na tratích, které auta nikdy neviděla</p>
            </div>
            <button type="button" class="ghost-button" data-new hidden>Nová kampaň</button>
        </div>

        <section class="cp-step" data-step="plan" aria-labelledby="cp-plan">
            <header><b>1 · Plán</b><h2 id="cp-plan" data-plan-title>Kam pošleš svůj rozpočet?</h2></header>
            <div data-plan-edit>
                <p class="kicker cp-label">Vyber až {{ $data['rules']['maxTracks'] }} tratě. Pořadí kliknutí = pořadí tréninku.</p>
                <div class="cp-pool" data-pool></div>
            </div>
            <div class="cp-strat">
                <p class="kicker cp-label">Rozpočet: šířka = generace, výška = auta v generaci</p>
                <div class="cp-blocks" data-blocks></div>
                <div class="cp-axis"><span>gen 1</span><span data-axis></span><span>gen {{ $data['rules']['generations'] }}</span></div>
                <div class="cp-budget" data-budget></div>
            </div>
            <div class="cp-choices">
                @foreach ($labels as $key => $options)
                    <div>
                        <p class="kicker" id="cp-{{ $key }}">{{ $titles[$key] }}</p>
                        <div class="cp-seg" role="group" aria-labelledby="cp-{{ $key }}" data-choice="{{ $key }}">
                            @foreach ($options as $value => $label)
                                <button type="button" data-value="{{ $value }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        <p class="cp-hint">{{ $hints[$key] }}</p>
                    </div>
                @endforeach
            </div>
            <div class="cp-lock" data-lock>
                <button type="button" data-submit>Zamknout plán a trénovat</button>
                <p data-lock-note>Po zamčení nejde nic změnit. Testovací tratě se losují až po tréninku.</p>
            </div>
            <p class="cp-error" role="alert" data-error hidden></p>
        </section>

        <section class="cp-step" data-step="training" aria-labelledby="cp-training" hidden>
            <header><b>2 · Trénink</b><h2 id="cp-training" data-training-title>Generace se jedou v pozadí</h2></header>
            <div class="cp-stage" data-stage="training">
                <div class="cp-pic">
                    <canvas data-canvas aria-label="Záznam jízdy nejlepších aut"></canvas>
                    <div class="cp-3d" data-stage3d hidden></div>
                    <div class="cp-tower"><header><span data-tower-title>Nejlepší auta</span><span data-gen></span></header><ol data-tower></ol></div>
                    <div class="cp-clock"><small data-clock-label>Záznam</small><span data-clock>0,0</span> s</div>
                    <div class="cp-third"><strong data-third></strong><span data-third-sub></span></div>
                    <p class="cp-loading" data-loading hidden>Načítám záznam…</p>
                </div>
                <div class="cp-tools">
                    <div class="cp-seg cp-view" role="group" aria-label="Pohled">
                        <button type="button" data-view="2d" aria-pressed="true">2D shora</button>
                        <button type="button" data-view="3d" aria-pressed="false">3D přenos</button>
                    </div>
                    <div class="cp-cams" data-cams hidden></div>
                    <p class="cp-status" data-status role="status"></p>
                </div>
            </div>
            <div class="cp-scrub">
                <div class="cp-blocks" data-scrub-blocks></div>
                <div class="cp-head" data-head></div>
            </div>
            <div class="cp-marks" data-marks></div>
            <div class="cp-tour"><button type="button" class="ghost-button" data-tour>Přehrát trénink ×2</button><p class="cp-hint">Klikni na kosočtverec a přehraj si začátek, půlku nebo konec tréninku na dané trati.</p></div>
        </section>

        <section class="cp-step" data-step="test" aria-labelledby="cp-test" hidden>
            <header><b>3 · Test</b><h2 id="cp-test">Tři nejlepší auta na tratích, které nikdy neviděla</h2></header>
            <div class="cp-verdict" data-verdict></div>
            <div class="cp-stage" data-stage="test">
                <div class="cp-pic">
                    <canvas data-canvas aria-label="Záznam testovací jízdy"></canvas>
                    <div class="cp-3d" data-stage3d hidden></div>
                    <div class="cp-tower"><header><span data-tower-title>Test</span><span data-gen></span></header><ol data-tower></ol></div>
                    <div class="cp-clock"><small data-clock-label>Záznam</small><span data-clock>0,0</span> s</div>
                    <div class="cp-third"><strong data-third></strong><span data-third-sub></span></div>
                    <p class="cp-loading" data-loading hidden>Načítám záznam…</p>
                </div>
                <div class="cp-tools">
                    <div class="cp-seg cp-view" role="group" aria-label="Pohled">
                        <button type="button" data-view="2d" aria-pressed="true">2D shora</button>
                        <button type="button" data-view="3d" aria-pressed="false">3D přenos</button>
                    </div>
                    <div class="cp-cams" data-cams hidden></div>
                    <p class="cp-status" data-status role="status"></p>
                </div>
            </div>
            <p class="kicker cp-label">Klasifikace · klikni na trať a přehraj ji</p>
            <div class="cp-table"><table class="cp-class" data-class></table></div>
        </section>
    </div>

    <script type="application/json" id="campaign-data">@json($data)</script>
    <script type="module" src="{{ asset('js/campaign.js') }}"></script>
@endsection
