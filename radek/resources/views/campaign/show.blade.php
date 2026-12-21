@extends('layouts.app')

@section('title', 'Kampaň')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/campaign.css') }}">
    @include('partials.three')
@endpush

@php
    $labels = [
        'starts' => ['scratch' => 'Od nuly'],
        'methods' => ['genetic' => 'Genetika', 'strategy' => 'Ev. strategie', 'policy_gradient' => 'Posilování', 'random' => 'Náhoda'],
        'curves' => ['constant' => 'Stálá', 'decay' => 'Klesá', 'restarts' => 'Restarty'],
        'styles' => ['distance_time' => 'Vyvážený', 'distance' => 'Opatrný', 'speed' => 'Riskantní'],
    ];
    // One line per option, shown under the group for the option that is pressed. ":saved" and
    // ":empty" are the saved-brain slots; {name} is the brain's name.
    $hints = [
        'starts' => [
            'scratch' => 'Auta začnou s náhodnými vahami a všechno se naučí v téhle kampani. Tréninkové tratě za 60 generací zvládnou, na nových zhruba každé třetí havaruje.',
            ':saved' => 'Trénink naváže na tvůj uložený mozek {name}. Auta jezdí od první generace a 60 generací ladí na nové tratě.',
            ':empty' => 'Sem se vejde mozek, který si uložíš. Po kampani ulož nejlepší auto a příští trénink může začít z něj.',
        ],
        'methods' => [
            'genetic' => 'Dva dobří rodiče se zkříží a potomek dostane trochu mutace. Populace hledá na mnoha místech naráz, proto je to nejjistější volba.',
            'strategy' => 'Jeden mozek a kolem něj desítky zamutovaných kopií. Mozek se posune tam, kde se kopie zlepšily. Plynulé, ale může uvíznout.',
            'policy_gradient' => 'Auto zkouší a co přineslo odměnu, dělá častěji. Silná metoda, na 60 generací ale sázka.',
            'random' => 'Žádné učení: každá generace jsou nová náhodná auta. Laťka, kterou ostatní metody musí porazit.',
        ],
        'curves' => [
            'constant' => 'Mutace je pořád stejně silná. Auta hledají až do konce, jemné doladění jim ale uteče.',
            'decay' => 'Ze začátku velké skoky, ke konci jemné ladění. Nejdřív najdeš ulici, pak číslo domu.',
            'restarts' => 'Síla mutace jde ve vlnách. Každá vlna populaci rozhoupe, aby nezamrzla u první dobré odpovědi.',
        ],
        'styles' => [
            'distance_time' => 'Nejdřív dojet, pak zrychlovat. Odměna za ujetou vzdálenost a za čas v cíli.',
            'distance' => 'Počítá se jen, jak daleko auto dojede. Na čase nezáleží, auta jezdí opatrně.',
            'speed' => 'Počítá se rychlost i za cenu havárie. Padají rekordy, v testu ale víc trosek.',
        ],
    ];
    $titles = ['starts' => 'Start', 'methods' => 'Metoda', 'curves' => 'Křivka učení', 'styles' => 'Styl jízdy'];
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
                            @if ($key === 'starts')
                                @for ($slot = 0; $slot < $data['savedLimit']; $slot++)
                                    <button type="button" data-slot="{{ $slot }}" aria-pressed="false" aria-disabled="true">Prázdné místo</button>
                                @endfor
                            @endif
                        </div>
                        <div class="cp-hint" data-hint='@json($hints[$key])' aria-live="polite"><b data-hint-lead>{{ reset($options) }}</b> <span data-hint-text>{{ reset($hints[$key]) }}</span></div>
                        @if ($key === 'starts')
                            <ul class="cp-saved" data-saved-list hidden aria-label="Uložené mozky"></ul>
                        @endif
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
                    <div class="cp-end" data-end hidden><strong></strong><span></span><button type="button" class="ghost-button" data-replay>↻ Přehrát znovu</button></div>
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
            <p class="kicker cp-label">Klasifikace · klikni na trať, nebo přímo na auto a sleduj jen jeho</p>
            <div class="cp-table"><table class="cp-class" data-class></table></div>
            <div class="cp-stage" data-stage="test">
                <div class="cp-tools cp-tools-top">
                    <div class="cp-seg cp-view" role="group" aria-label="Pohled">
                        <button type="button" data-view="2d" aria-pressed="true">2D shora</button>
                        <button type="button" data-view="3d" aria-pressed="false">3D přenos</button>
                    </div>
                    <div class="cp-cams" data-cams hidden></div>
                    <p class="cp-status" data-status role="status"></p>
                </div>
                <div class="cp-pic">
                    <canvas data-canvas aria-label="Záznam testovací jízdy"></canvas>
                    <div class="cp-3d" data-stage3d hidden></div>
                    <div class="cp-tower"><header><span data-tower-title>Test</span><span data-gen></span></header><ol data-tower></ol></div>
                    <div class="cp-clock"><small data-clock-label>Záznam</small><span data-clock>0,0</span> s</div>
                    <div class="cp-third"><strong data-third></strong><span data-third-sub></span></div>
                    <div class="cp-ident" data-ident hidden>
                        <div class="cp-station"><b>NEUROAUTA</b><span>TEST GT</span></div>
                        <div class="cp-title">
                            <small></small>
                            <strong></strong>
                            <span></span>
                        </div>
                    </div>
                    <div class="cp-intro-label" data-intro-label hidden>
                        <b></b><span><small></small><strong></strong></span>
                    </div>
                    <button class="cp-skip" type="button" data-skip-intro hidden>Přeskočit úvod ›</button>
                    <div class="cp-end" data-end hidden><strong></strong><span></span><ol class="cp-podium" data-podium aria-label="Pořadí" hidden></ol><button type="button" class="ghost-button" data-replay>↻ Přehrát znovu</button></div>
                    <p class="cp-loading" data-loading hidden>Načítám záznam…</p>
                    <aside class="cp-brain" data-brain hidden data-open="true" aria-label="Neuronová síť vedoucího auta">
                        <h2><button type="button" data-brain-toggle aria-expanded="true">Mozek auta <span data-brain-car>1</span><i aria-hidden="true"></i></button></h2>
                        <canvas data-brain-canvas aria-hidden="true"></canvas>
                        <dl class="cp-brain-out">
                            <div><dt>Zatáčení</dt><dd data-steer>–</dd><span class="cp-gauge" data-steer-gauge><i></i></span></div>
                            <div><dt>Plyn</dt><dd data-throttle>–</dd><span class="cp-gauge is-bar" data-throttle-gauge><i></i></span></div>
                            <div><dt>Brzda</dt><dd data-brake>–</dd><span class="cp-gauge is-bar is-brake" data-brake-gauge><i></i></span></div>
                        </dl>
                    </aside>
                </div>
                <div class="cp-transport">
                    <button type="button" class="cp-play" data-play data-state="pause" aria-label="Pauza">
                        <svg viewBox="0 0 16 16" aria-hidden="true"><path class="i-play" d="M4 2.5v11l9-5.5z"/><path class="i-pause" d="M3.5 2.5h3v11h-3zM9.5 2.5h3v11h-3z"/><path class="i-again" d="M8 2.5a5.5 5.5 0 1 1-5.2 3.7l1.9.6A3.5 3.5 0 1 0 8 4.5v2L4.5 3.5 8 .5z"/></svg>
                        <span>Pauza</span>
                    </button>
                    <input type="range" class="cp-seek" data-seek min="0" max="1" step="any" value="0" aria-label="Posun v záznamu">
                    <div class="cp-seg cp-rate" role="group" aria-label="Rychlost">
                        @foreach (['0.5' => '×0,5', '1' => '×1', '2' => '×2', '4' => '×4'] as $value => $label)
                            <button type="button" data-rate="{{ $value }}" aria-pressed="{{ $value === '1' ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <button type="button" class="cp-full" data-fullscreen aria-pressed="false" aria-label="Celá obrazovka" title="Celá obrazovka (F)">
                        <svg viewBox="0 0 16 16" aria-hidden="true"><path class="i-enter" d="M2 6V2h4v1.6H3.6V6zM10 2h4v4h-1.6V3.6H10zM14 10v4h-4v-1.6h2.4V10zM6 14H2v-4h1.6v2.4H6z"/><path class="i-exit" d="M4.4 2H6v4H2V4.4h2.4zM10 2h1.6v2.4H14V6h-4zM14 10v1.6h-2.4V14H10v-4zM2 10h4v4H4.4v-2.4H2z"/></svg>
                    </button>
                </div>
            </div>
        </section>
    </div>

    <script type="application/json" id="campaign-data">@json($data)</script>
    <script type="module" src="{{ asset('js/campaign.js') }}"></script>
@endsection
