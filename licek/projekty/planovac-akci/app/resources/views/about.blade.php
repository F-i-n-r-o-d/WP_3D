@php
    $steps = [
        ['Někdo vypíše akci', 'Nastaví kapacitu, nejmenší počet lidí, uzávěrku a kauci v SLV.', 'bg-lemon'],
        ['Přihlásíš se', 'Kauce se ti strhne z peněženky a zamkne. Do uzávěrky se můžeš odhlásit a dostaneš ji zpět.', 'bg-lilac'],
        ['Přijde uzávěrka', 'Sešlo se dost lidí? Akce platí. Nesešlo? Akce se ruší a kauce se všem vrátí.', 'bg-sky2'],
        ['Přijdeš na místo', 'Organizátor ti ukáže kód, zadáš ho u akce a tím potvrdíš, že jsi dorazil.', 'bg-mint'],
    ];
    $rules = [
        'Po registraci dostaneš '.\App\Services\TokenService::WELCOME_BONUS.' SLV na začátek.',
        'Kdo přišel, dostane po akci kauci zpět.',
        'Kdo nepřišel, o kauci přijde. Propadlé kauce se rovným dílem rozdělí mezi ty, kdo přišli.',
        'Co po dělení zbude, zůstává systému. Stejně tak všechno, když nepřijde nikdo.',
        'SLV je jen školní měna. Nedá se koupit ani vyměnit za peníze.',
    ];
@endphp
<x-app-layout>
    <x-slot name="header"><h2>O aplikaci</h2></x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">

            <section class="px-frame px-dither bg-lemon p-6 sm:p-8">
                <p class="font-pixel max-w-3xl text-4xl leading-none sm:text-5xl">Přijdu! je plánovač akcí, kde slovo něco stojí.</p>
                <p class="mt-4 max-w-2xl">Na akci se přihlašuješ s kaucí v tokenech SLOVO (SLV). Když dorazíš, kauci dostaneš zpět. Když ne, rozdělí si ji ti, kdo přišli.</p>
            </section>

            <h2 class="mt-10 text-4xl">Jak to funguje</h2>
            <ol class="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($steps as [$title, $text, $tone])
                    <li class="px-frame px-pop bg-white" style="--n: {{ $loop->index }}">
                        <div class="font-pixel {{ $tone }} px-5 py-2 text-5xl leading-none shadow-[inset_0_-4px_0_0_rgb(var(--c-ink))]">{{ $loop->iteration }}</div>
                        <div class="p-5">
                            <p class="font-semibold">{{ $title }}</p>
                            <p class="mt-1 text-sm text-muted">{{ $text }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>

            <div class="mt-10 grid gap-6 lg:grid-cols-3">
                <section id="pravidla" class="px-frame bg-white p-6 sm:p-8 lg:col-span-2">
                    <h2 class="flex items-center gap-3 text-4xl"><x-px-icon name="coin" :size="32" />Pravidla SLV</h2>
                    <ul class="mt-3">
                        @foreach ($rules as $rule)
                            <li class="flex gap-3 border-b-2 border-dotted border-ink/30 py-3 last:border-0">
                                <span class="mt-1.5 h-2.5 w-2.5 shrink-0 bg-brand" aria-hidden="true"></span>{{ $rule }}
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-4 text-sm text-muted">Každý pohyb SLV je blok v řetězci, který si může kdokoli projít a ověřit. <a class="px-link" href="{{ route('chain.index') }}">Průzkumník řetězce</a></p>
                </section>

                <section class="px-frame bg-white p-6">
                    <h2 class="text-4xl">Autor</h2>
                    <dl class="mt-3 space-y-3">
                        <div>
                            <dt class="px-label">Vytvořil</dt>
                            <dd>{{ config('prijdu.author') }}</dd>
                        </div>
                        <div>
                            <dt class="px-label">Projekt</dt>
                            <dd>Školní projekt do předmětu Webové projekty</dd>
                        </div>
                        @if (config('prijdu.school'))
                            <div>
                                <dt class="px-label">Škola</dt>
                                <dd>{{ config('prijdu.school') }}</dd>
                            </div>
                        @endif
                        @if (config('prijdu.contact'))
                            <div>
                                <dt class="px-label">Kontakt</dt>
                                <dd><a class="px-link break-all" href="mailto:{{ config('prijdu.contact') }}">{{ config('prijdu.contact') }}</a></dd>
                            </div>
                        @endif
                        <div>
                            <dt class="px-label">Postaveno na</dt>
                            <dd>Laravel, Blade, Tailwind, Alpine.js, SQLite</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <section id="udaje" class="px-frame mt-6 bg-white p-6 sm:p-8">
                <h2 class="text-4xl">Tvoje údaje</h2>
                <div class="mt-3 grid gap-x-10 gap-y-5 md:grid-cols-3">
                    <div>
                        <p class="px-label">Co ukládáme</p>
                        <p>Jméno, e-mail, heslo (jen jako otisk, ne čitelně), tvoje akce, přihlášky a pohyby SLV.</p>
                    </div>
                    <div>
                        <p class="px-label">Co je vidět veřejně</p>
                        <p>Jméno u akcí, které pořádáš nebo na které jsi přihlášený, a u pohybů SLV v řetězci. E-mail veřejně vidět není.</p>
                    </div>
                    <div>
                        <p class="px-label">Smazání účtu</p>
                        <p>Účet si smažeš v profilu. Bloky v řetězci zůstanou, místo jména u nich bude „smazaný účet“.</p>
                    </div>
                </div>
                <p class="mt-5 text-sm text-muted">Aplikace používá jen nezbytné cookies pro přihlášení. Noční režim si pamatuje tvůj prohlížeč. Údaje nikomu nepředáváme.</p>
            </section>
        </div>
    </div>
</x-app-layout>
