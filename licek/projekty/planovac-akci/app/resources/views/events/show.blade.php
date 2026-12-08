@php
    $tones = ['bg-lemon', 'bg-lilac', 'bg-peach', 'bg-mint', 'bg-sky2'];
    $tone = $tones[$event->id % count($tones)];
    $count = $event->participantCount();
    $fill = min(100, (int) round($count / max(1, $event->capacity) * 100));
    $minMark = min(100, (int) round($event->min_participants / max(1, $event->capacity) * 100));
    $rows = [
        ['Začátek', $event->starts_at->format('j. n. Y, H:i')],
        ['Konec', $event->ends_at?->format('j. n. Y, H:i') ?? '–'],
        ['Uzávěrka přihlášek', $event->deadline_at->format('j. n. Y, H:i')],
        ['Kauce', $event->deposit ? $event->deposit.' SLV' : 'bez kauce'],
        ['Minimum lidí', $event->min_participants],
    ];
@endphp
<x-app-layout>
    <div class="py-8">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            @include('partials.flash')

            <div class="grid gap-4 lg:grid-cols-3">
                {{-- Hlavní barevná karta --}}
                <div class="relative overflow-hidden rounded-4xl {{ $tone }} p-7 lg:col-span-2">
                    <div class="pointer-events-none absolute -right-12 -top-12 h-52 w-52 rounded-full bg-white/30"></div>
                    <div class="relative">
                        <div class="flex items-center justify-between">
                            <a href="{{ route('events.index') }}" class="flex h-10 w-10 items-center justify-center rounded-full bg-white text-lg font-bold" aria-label="Zpět">←</a>
                            <span class="rounded-full bg-ink/10 px-3 py-1 text-xs font-semibold">{{ $event->statusLabel() }}</span>
                        </div>
                        <h1 class="mt-8 max-w-lg text-4xl font-extrabold leading-[1.05] tracking-tight sm:text-5xl">{{ $event->title }}</h1>
                        <p class="mt-3 text-sm text-ink/60">Pořádá <strong class="text-ink">{{ $event->author->name }}</strong></p>
                        <p class="mt-6 max-w-xl whitespace-pre-line text-ink/80">{{ $event->description ?: 'Autor zatím nepřidal popis.' }}</p>

                        @can('update', $event)
                            <div class="mt-6 flex gap-2">
                                <a href="{{ route('events.edit', $event) }}" class="rounded-full bg-white px-4 py-2 text-sm font-semibold">Upravit</a>
                                <form method="POST" action="{{ route('events.destroy', $event) }}" onsubmit="return confirm('Opravdu smazat akci?')">
                                    @csrf @method('DELETE')
                                    <button class="rounded-full bg-ink/10 px-4 py-2 text-sm font-semibold hover:bg-ink hover:text-white">Smazat</button>
                                </form>
                            </div>
                        @endcan
                    </div>
                </div>

                {{-- Panel s přihláškou --}}
                <aside class="rounded-4xl bg-white p-6 lg:row-span-2">
                    <div class="flex items-end justify-between">
                        <p class="text-5xl font-extrabold">{{ $count }}<span class="text-xl text-ink/30">/{{ $event->capacity }}</span></p>
                        <span class="rounded-full {{ $event->missingCount() ? 'bg-peach' : 'bg-mint' }} px-3 py-1 text-xs font-bold">
                            {{ $event->missingCount() ? 'chybí '.$event->missingCount() : 'minimum ✓' }}
                        </span>
                    </div>
                    <div class="relative mt-4 h-2 rounded-full bg-canvas">
                        <div class="h-2 rounded-full bg-ink" style="width: {{ $fill }}%"></div>
                        <div class="absolute -top-1 h-4 w-0.5 rounded bg-ink/40" style="left: {{ $minMark }}%"></div>
                    </div>
                    <p class="mt-2 text-xs text-ink/50">Čárka = minimum · volno {{ $event->freeSpots() }}</p>

                    @if ($event->deadline_at->isFuture())
                        <div x-data="countdown('{{ $event->deadline_at->toIso8601String() }}')" x-init="start()" class="mt-6 rounded-3xl bg-lemon p-4">
                            <p class="text-xs font-semibold text-ink/60">Do uzávěrky zbývá</p>
                            <p class="mt-1 text-2xl font-extrabold tabular-nums" x-text="text">…</p>
                        </div>
                    @endif

                    <div class="mt-6">
                        @guest
                            <a href="{{ route('login') }}" class="block rounded-full bg-ink py-4 text-center font-bold text-white">Přihlas se a přijď</a>
                        @else
                            @if (auth()->id() === $event->user_id)
                                <p class="rounded-full bg-canvas py-4 text-center text-sm font-semibold">Tohle je tvoje akce</p>
                            @elseif ($isRegistered)
                                <p class="rounded-full bg-mint py-4 text-center font-bold">Jsi přihlášený ✓</p>
                                @if ($event->unregistrationOpen())
                                    <form method="POST" action="{{ route('registrations.destroy', $event) }}" class="mt-2">
                                        @csrf @method('DELETE')
                                        <button class="w-full py-2 text-sm text-ink/50 hover:text-ink">Odhlásit se</button>
                                    </form>
                                @else
                                    <p class="mt-2 text-center text-xs text-ink/50">Po uzávěrce se už odhlásit nelze.</p>
                                @endif
                            @elseif ($event->registrationOpen() && ! $event->isFull())
                                <form method="POST" action="{{ route('registrations.store', $event) }}">
                                    @csrf
                                    <button class="w-full rounded-full bg-ink py-4 text-lg font-extrabold text-white transition hover:bg-ink/85">Přijdu!</button>
                                </form>
                                @if ($event->deposit)
                                    <p class="mt-2 text-center text-xs text-ink/50">Zamkne se kauce {{ $event->deposit }} SLV, po check-inu se vrátí.</p>
                                @endif
                            @else
                                <p class="rounded-full bg-canvas py-4 text-center text-sm font-semibold">{{ $event->isFull() ? 'Akce je plná' : 'Přihlašování je uzavřené' }}</p>
                            @endif
                        @endguest
                    </div>

                    <button type="button" x-data="{ ok: false }" @click="navigator.clipboard.writeText(window.location.href); ok = true; setTimeout(() => ok = false, 2000)"
                            class="mt-3 w-full rounded-full border border-ink/10 py-3 text-sm font-semibold hover:border-ink/30">
                        <span x-show="!ok">Zkopírovat odkaz</span><span x-show="ok" x-cloak>Zkopírováno ✓</span>
                    </button>
                </aside>

                {{-- Seznam údajů (styl „profil“) --}}
                <div class="rounded-4xl bg-white p-3 lg:col-span-2">
                    @foreach ($rows as [$label, $value])
                        <div class="flex items-center justify-between rounded-3xl px-4 py-3.5 hover:bg-canvas">
                            <span class="text-sm text-ink/60">{{ $label }}</span>
                            <span class="font-bold">{{ $value }}</span>
                        </div>
                    @endforeach
                    <div class="flex items-center justify-between rounded-3xl px-4 py-3.5 hover:bg-canvas">
                        <span class="text-sm text-ink/60">Místo</span>
                        <a href="https://mapy.cz/zakladni?q={{ urlencode($event->location) }}" target="_blank" rel="noopener" class="font-bold underline decoration-ink/20 underline-offset-4 hover:decoration-ink">{{ $event->location }} ↗</a>
                    </div>
                </div>

                @can('viewParticipants', $event)
                    <div class="rounded-4xl bg-white p-6 lg:col-span-2">
                        <h2 class="mb-3 text-lg font-extrabold">Účastníci <span class="text-ink/40">{{ $participants->count() }}</span></h2>
                        <div class="flex flex-wrap gap-2">
                            @forelse ($participants as $i => $p)
                                <span class="flex items-center gap-2 rounded-full {{ $tones[$i % count($tones)] }} py-1 pl-1 pr-4 text-sm font-semibold">
                                    <span class="flex h-7 w-7 items-center justify-center rounded-full bg-white text-xs font-bold">{{ mb_substr($p->name, 0, 1) }}</span>
                                    {{ $p->name }}
                                </span>
                            @empty
                                <p class="text-sm text-ink/50">Zatím nikdo. Pošli kamarádům odkaz.</p>
                            @endforelse
                        </div>
                    </div>
                @endcan
            </div>
        </div>
    </div>
</x-app-layout>
