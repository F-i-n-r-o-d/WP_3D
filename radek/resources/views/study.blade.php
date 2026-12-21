@extends('layouts.app')

@section('title', 'Jak to funguje')

@section('content')
    {{-- Public study page for the school defense: the whole project in five short parts. --}}
    <div class="study">
        <div class="page-head">
            <h1>Jak to funguje</h1>
            <p class="kicker">Celý projekt na jedné stránce · pět krátkých částí</p>
        </div>

        <section class="study-section" aria-labelledby="study-idea">
            <h2 id="study-idea">1 · Celý projekt v jedné větě</h2>
            <p class="lead">Naučíš auta řídit na okruzích, které sám vybereš, a pak jeden vítěz jednou pojede trať, kterou nikdy neviděl.</p>
            <figure class="study-figure">
                <div class="study-flow">
                    <div class="study-node">
                        <b>Trénink</b>
                        <span>Až 6 stintů. Stint = 10 generací po 100 autech na okruhu, který zvolíš (Monako, Silverstone, Spa, Monza).</span>
                    </div>
                    <span class="study-arrow" aria-hidden="true">→</span>
                    <div class="study-node">
                        <b>Šampion</b>
                        <span>Vybereš jedno auto. Jeho váhy se zmrazí.</span>
                    </div>
                    <span class="study-arrow" aria-hidden="true">→</span>
                    <div class="study-node">
                        <b>Zkouška</b>
                        <span>Jedna jízda na Nordschleife. Výsledek se uloží a jde do pořadí.</span>
                    </div>
                </div>
                <figcaption>Otázka projektu: přenese se dovednost na trať, kterou auto při tréninku nevidělo?</figcaption>
            </figure>
        </section>

        <section class="study-section" aria-labelledby="study-drive">
            <h2 id="study-drive">2 · Jak auto řídí</h2>
            <p>Každý snímek se opakuje totéž. Během jízdy se váhy nemění: auto jen používá, co se naučilo.</p>
            <figure class="study-figure">
                <div class="study-flow">
                    <div class="study-node">
                        <b>{{ config('neuro.inputs') }} vstupů</b>
                        <span>5 paprsků měří vzdálenost ke kraji trati, šestý je rychlost, sedmý přilnavost povrchu pod autem a osmý sklon cesty.</span>
                    </div>
                    <span class="study-arrow" aria-hidden="true">→</span>
                    <div class="study-node">
                        <b>Neuronová síť</b>
                        <span>Váhy čísla zkombinují.</span>
                    </div>
                    <span class="study-arrow" aria-hidden="true">→</span>
                    <div class="study-node">
                        <b>2 výstupy</b>
                        <span>Volant a chtěná rychlost.</span>
                    </div>
                    <span class="study-arrow" aria-hidden="true">→</span>
                    <div class="study-node">
                        <b>Fyzika</b>
                        <span>Auto se posune a paprsky měří znovu.</span>
                    </div>
                </div>
            </figure>
        </section>

        <section class="study-section" aria-labelledby="study-learn">
            <h2 id="study-learn">3 · Jak se auta učí</h2>
            <p>Žádné učení z příkladů. Je to evoluce: lepší řidiči mají děti, horší vypadnou.</p>
            <div class="howto study-howto">
                <ol>
                    <li>
                        <span class="lab-num">1</span>
                        <h3>Všichni jedou</h3>
                        <p>Generace je 100 aut s různými váhami. Simulace každému dá skóre: jak daleko dojel; kdo dojede do cíle, dostane 1000 bodů navíc a další bod za každý ušetřený krok.</p>
                    </li>
                    <li>
                        <span class="lab-num">2</span>
                        <h3>Nejlepší přežijí</h3>
                        <p>Dva nejlepší jdou dál beze změny. Rodiče pro zbytek se vybírají turnajem: ze tří náhodných aut vyhraje to nejlepší.</p>
                    </li>
                    <li>
                        <span class="lab-num">3</span>
                        <h3>Děti s malou změnou</h3>
                        <p>Dítě smíchá váhy dvou rodičů a pár jich náhodně posune. Tím vznikne další generace.</p>
                    </li>
                </ol>
            </div>
        </section>

        <section class="study-section" aria-labelledby="study-parts">
            <h2 id="study-parts">4 · Architektura</h2>
            <p>Klikneš na tlačítko a server trénuje na pozadí. Prohlížeč se jen ptá, jak to jde, a kreslí uložené jízdy.</p>
            <figure class="study-figure">
                <div class="study-flow">
                    <div class="study-node">
                        <b>Prohlížeč</b>
                        <span>Blade stránky, JavaScript kreslí jízdy na canvas.</span>
                    </div>
                    <span class="study-arrow" aria-hidden="true">→</span>
                    <div class="study-node">
                        <b>Laravel</b>
                        <span>Kontrolér ověří požadavek a zařadí <code>TrainRunJob</code> do fronty.</span>
                    </div>
                    <span class="study-arrow" aria-hidden="true">→</span>
                    <div class="study-node">
                        <b>Worker</b>
                        <span>Počítá generace v čistém PHP (<code>app/Neuro</code>).</span>
                    </div>
                    <span class="study-arrow" aria-hidden="true">→</span>
                    <div class="study-node">
                        <b>SQLite</b>
                        <span>Uloží váhy a skóre každé generace.</span>
                    </div>
                </div>
            </figure>

            <h3>Kde co najdeš v kódu</h3>
            <table class="study-table">
                <thead>
                    <tr><th scope="col">Část</th><th scope="col">Co dělá</th><th scope="col">Soubory</th></tr>
                </thead>
                <tbody>
                    <tr><th scope="row">Mozek a fyzika</th><td>Síť, auto, paprsky v mřížce trati, evoluce.</td><td><code>app/Neuro</code>: <code>NeuralNetwork</code>, <code>Car</code>, <code>TrackGrid</code>, <code>Evolution</code>, <code>Simulation</code></td></tr>
                    <tr><th scope="row">Trénink</th><td>Spustí a hlídá trénink, ukládá generace.</td><td><code>TrainingService</code>, <code>TrainRunJob</code></td></tr>
                    <tr><th scope="row">Kampaň</th><td>Hráč zamkne plán (tratě, rozpočet generací a aut, start, metoda, křivka učení), auta se natrénují v pozadí a tři nejlepší jedou test na tratích, které nikdy neviděla.</td><td><code>CampaignService</code>, <code>CampaignController</code></td></tr>
                    <tr><th scope="row">Ochrana zkoušky</th><td>Nordschleife se nedá použít k tréninku, závodu ani v žebříčku.</td><td><code>Track::trainable</code>, <code>is_exam</code></td></tr>
                </tbody>
            </table>
        </section>

        <section class="study-section" aria-labelledby="study-qa">
            <h2 id="study-qa">5 · Tři otázky u obhajoby</h2>
            <div class="study-qa">
                <p><b>Proč Nordschleife nesmí být v tréninku ani ve skóre?</b> Kdyby šlo zkoušku vidět dřív, vybral bys šampiona podle ní a zkouška by nic nedokazovala.</p>
                <p><b>Proč obraz někdy přeskočí generaci?</b> Trénink běží na serveru zvlášť. Prohlížeč se ptá jen občas, takže může ukázat dvanáctou generaci, i když auto prošlo i osmou.</p>
                <p><b>Vyhrává vždy pestrý kalendář okruhů?</b> Nevíme. Poctivé srovnání potřebuje stejný rozpočet a stejné začáteční auta. Jedna pěkná jízda ukáže, jak to funguje, ne že to funguje.</p>
            </div>
        </section>
    </div>
@endsection
