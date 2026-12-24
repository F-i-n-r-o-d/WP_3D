@php
    $tones = ['bg-peach', 'bg-lilac', 'bg-mint', 'bg-sky2', 'bg-lemon'];
    $tone = $tones[$event->id % count($tones)];
    $count = $event->participantCount();
    $missing = $event->missingCount();
    $blocks = $event->capacity <= 16;
    $fill = min(100, (int) round($count / max(1, $event->capacity) * 100));
    $minMark = min(100, (int) round($event->min_participants / max(1, $event->capacity) * 100));
    $arrived = $participants->whereNotNull('pivot.checked_in_at')->count();
    $rows = [
        ['Začátek', $event->starts_at->format('j. n. Y, H:i')],
        ['Konec', $event->ends_at?->format('j. n. Y, H:i') ?? 'neuveden'],
        ['Uzávěrka přihlášek', $event->deadline_at->format('j. n. Y, H:i')],
        ['Kauce', $event->deposit ? $event->deposit.' SLV' : 'bez kauce'],
        ['Minimum lidí', $event->min_participants],
    ];
@endphp
<x-app-layout>
    <div class="py-8">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            @include('partials.flash')

            <a href="{{ route('events.index') }}" class="mb-4 inline-flex min-h-[44px] items-center gap-2 text-sm font-semibold text-ink underline">← Zpět na akce</a>

            <div class="grid items-start gap-6 lg:grid-cols-3">
                <div class="space-y-6 lg:col-span-2">
                    {{-- Hlavička akce --}}
                    <section class="px-frame bg-white">
                        <div class="px-dither {{ $tone }} flex items-start justify-between gap-4 p-6 shadow-[inset_0_-4px_0_0_rgb(var(--c-ink))] sm:p-8">
                            <div>
                                <p class="mb-3 text-xs font-semibold uppercase tracking-[0.12em]">{{ $event->starts_at->format('j. n. Y · H:i') }}</p>
                                <h1 class="text-5xl sm:text-7xl">{{ $event->title }}</h1>
                                <p class="mt-3 text-sm">Pořádá <strong>{{ $event->author->name }}</strong></p>
                            </div>
                            <span class="shrink-0 bg-[#FFFDF6] px-3 py-1.5 text-xs font-bold uppercase tracking-[0.08em] text-[#1E1B3A] shadow-[0_0_0_2px_#1E1B3A]">{{ $event->statusLabel() }}</span>
                        </div>
                        <div class="p-6 sm:p-8">
                            <p class="max-w-[62ch] whitespace-pre-line text-[17px] leading-relaxed">{{ $event->description ?: 'Pořadatel zatím nepřidal popis.' }}</p>
                            @can('update', $event)
                                <div class="mt-6 flex flex-wrap gap-2">
                                    <a href="{{ route('events.edit', $event) }}" class="px-btn px-btn-sm px-btn-ghost">Upravit</a>
                                    <form method="POST" action="{{ route('events.destroy', $event) }}" onsubmit="return confirm('Opravdu smazat akci? Všem přihlášeným se vrátí kauce.')">
                                        @csrf @method('DELETE')
                                        <button class="px-btn px-btn-sm px-btn-red">Smazat</button>
                                    </form>
                                </div>
                            @endcan
                        </div>
                    </section>

                    {{-- Údaje --}}
                    <section class="px-frame bg-white px-6 py-2 sm:px-8">
                        <dl>
                            @foreach ($rows as [$label, $value])
                                <div class="flex items-center justify-between gap-4 border-b-2 border-dotted border-ink/30 py-3.5">
                                    <dt class="text-sm text-muted">{{ $label }}</dt>
                                    <dd class="text-right font-semibold">{{ $value }}</dd>
                                </div>
                            @endforeach
                            <div class="flex items-center justify-between gap-4 py-3.5">
                                <dt class="text-sm text-muted">Místo</dt>
                                <dd class="text-right font-semibold">
                                    <a href="https://mapy.cz/zakladni?q={{ urlencode($event->location) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 underline"><x-px-icon name="pin" :size="18" />{{ $event->location }}</a>
                                </dd>
                            </div>
                        </dl>
                    </section>

                    @can('viewParticipants', $event)
                        {{-- Kód pro check-in (jen pořadatel a admin) --}}
                        <section class="px-frame flex flex-wrap items-center justify-between gap-4 bg-panel p-6 text-[#FFFDF6] sm:px-8">
                            <div>
                                <h2 class="text-3xl">Kód pro check-in</h2>
                                <p class="mt-1 max-w-sm text-sm text-[#D9D5F0]">Ukaž ho lidem až na místě. Zadat jde od 30 minut před začátkem do konce akce.</p>
                            </div>
                            <p class="font-pixel bg-coin px-5 py-2 text-6xl leading-none tracking-[0.2em] text-[#1E1B3A] shadow-[0_0_0_4px_#FFFDF6]">{{ $event->checkin_code }}</p>
                        </section>

                        <section class="px-frame bg-white p-6 sm:p-8">
                            <div class="mb-4 flex flex-wrap items-center gap-3">
                                <h2 class="text-3xl">Účastníci <span class="text-muted">{{ $participants->count() }}</span></h2>
                                @if ($arrived)
                                    <span class="px-line bg-mint px-2.5 py-1 text-xs font-bold">dorazilo {{ $arrived }}</span>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-2.5">
                                @forelse ($participants as $i => $p)
                                    <span class="px-line flex items-center gap-2 py-1 pl-1 pr-3 text-sm font-semibold {{ $p->pivot->checked_in_at ? 'bg-mint' : 'bg-white' }}">
                                        <span class="font-pixel px-line flex h-8 w-8 items-center justify-center {{ $tones[$i % count($tones)] }} text-2xl leading-none">{{ mb_substr($p->name, 0, 1) }}</span>
                                        {{ $p->name }}
                                        @if ($p->pivot->checked_in_at) <x-px-icon name="check" :size="16" /><span class="sr-only">dorazil</span> @endif
                                    </span>
                                @empty
                                    <p class="text-sm text-muted">Zatím nikdo. Pošli kamarádům odkaz.</p>
                                @endforelse
                            </div>
                        </section>
                    @endcan
                </div>

                {{-- Panel s přihláškou --}}
                <aside class="px-frame space-y-5 bg-white p-6 lg:sticky lg:top-6">
                    <div>
                        <div class="flex items-end justify-between gap-3">
                            <p class="font-pixel text-7xl leading-[0.85]">{{ $count }}<span class="text-3xl text-muted"> / {{ $event->capacity }}</span></p>
                            @if (in_array($event->status, ['pending', 'confirmed'], true))
                                <span class="px-line px-2.5 py-1 text-xs font-bold {{ $missing ? 'bg-peach' : 'bg-mint' }}">
                                    {{ $missing ? 'chybí '.$missing : 'minimum splněno' }}
                                </span>
                            @endif
                        </div>
                        <div class="mt-4">
                            @if ($blocks)
                                <div class="px-seats" role="img" aria-label="{{ $count }} z {{ $event->capacity }} míst">
                                    @for ($k = 0; $k < $event->capacity; $k++)
                                        <i style="--k: {{ $k }}" class="{{ $k < $count ? 'on' : '' }} {{ $k === $event->min_participants - 1 && $event->min_participants < $event->capacity ? 'min' : '' }}"></i>
                                    @endfor
                                </div>
                            @else
                                <div class="px-line relative h-3 bg-empty" role="img" aria-label="{{ $count }} z {{ $event->capacity }} míst">
                                    <div class="h-3 bg-ink" style="width: {{ $fill }}%"></div>
                                    <div class="absolute -top-1 h-5 w-[3px] bg-brand" style="left: {{ $minMark }}%"></div>
                                </div>
                            @endif
                            <p class="mt-2 text-xs text-muted">{{ $event->min_participants < $event->capacity ? 'Červená čárka je minimum · ' : '' }}volno {{ $event->freeSpots() }}</p>
                        </div>
                    </div>

                    @if ($event->deadline_at->isFuture())
                        <div x-data="countdown('{{ $event->deadline_at->toIso8601String() }}')" x-init="start()" class="bg-panel p-4 text-[#FFFDF6]">
                            <p class="text-xs font-semibold uppercase tracking-[0.12em] text-[#BDB7E0]">Do uzávěrky zbývá</p>
                            <p class="font-pixel mt-1 text-4xl leading-none tabular-nums text-coin" x-text="text">…</p>
                        </div>
                    @endif

                    <div>
                        @guest
                            <a href="{{ route('login') }}" class="px-btn px-btn-red !flex">Přihlas se a přijď</a>
                        @else
                            @if ($outcome)
                                {{-- Akce je vyhodnocená: co se stalo s kaucí --}}
                                @if ($event->status === 'cancelled')
                                    <div class="px-line bg-peach p-4">
                                        <p class="font-pixel text-3xl leading-none">Akce se zrušila</p>
                                        <p class="mt-2 text-sm">Nesešlo se minimum lidí.{{ $outcome['returned'] ? ' Kauce '.$outcome['returned'].' SLV se ti vrátila.' : '' }}</p>
                                    </div>
                                @elseif ($outcome['forfeited'])
                                    <div class="px-line bg-peach p-4">
                                        <p class="font-pixel text-3xl leading-none">Nedorazil jsi</p>
                                        <p class="mt-2 text-sm">Kauce {{ $outcome['forfeited'] }} SLV propadla a rozdělili si ji ti, kdo přišli.</p>
                                    </div>
                                @else
                                    <div class="px-line bg-mint p-4">
                                        <p class="font-pixel flex items-center gap-2 text-3xl leading-none"><x-px-icon name="check" :size="20" />Dodržel jsi slovo</p>
                                        <p class="mt-2 text-sm">
                                            @if ($outcome['returned']) Kauce {{ $outcome['returned'] }} SLV se ti vrátila. @endif
                                            @if ($outcome['reward']) K tomu máš {{ $outcome['reward'] }} SLV od těch, kdo nepřišli. @endif
                                            @if (! $outcome['returned'] && ! $outcome['reward']) Akce byla bez kauce. @endif
                                        </p>
                                    </div>
                                @endif
                            @elseif (auth()->id() === $event->user_id)
                                <p class="px-line bg-canvas py-3.5 text-center text-sm font-semibold">Tohle je tvoje akce</p>
                            @elseif ($isRegistered)
                                @if ($isCheckedIn)
                                    <p class="px-line flex items-center justify-center gap-2 bg-mint py-3.5 font-bold"><x-px-icon name="check" :size="18" />Účast potvrzena</p>
                                @elseif ($event->checkinOpen())
                                    <form method="POST" action="{{ route('checkin.store', $event) }}" class="px-line bg-lilac p-4">
                                        @csrf
                                        <label for="code" class="text-xs font-semibold uppercase tracking-[0.1em]">Kód od pořadatele</label>
                                        <input id="code" name="code" maxlength="10" autocomplete="off" autocapitalize="characters"
                                               class="font-pixel px-input mt-2 !min-h-[60px] w-full text-center text-5xl uppercase tracking-[0.3em]">
                                        @error('code')<p class="mt-2 text-xs font-semibold text-brand">{{ $message }}</p>@enderror
                                        <button class="px-btn !mx-0 mt-4 !flex w-full">Potvrdit účast</button>
                                    </form>
                                @else
                                    <p class="px-line flex items-center justify-center gap-2 bg-mint py-3.5 font-bold"><x-px-icon name="check" :size="18" />Slovo dáno</p>
                                    @if ($event->unregistrationOpen())
                                        <form method="POST" action="{{ route('registrations.destroy', $event) }}" class="mt-1 text-center">
                                            @csrf @method('DELETE')
                                            <button class="min-h-[44px] text-sm text-muted underline hover:text-ink">Odhlásit se{{ $event->deposit ? ' a vrátit kauci' : '' }}</button>
                                        </form>
                                    @else
                                        <p class="mt-2 text-center text-xs text-muted">Po uzávěrce se už odhlásit nelze.</p>
                                    @endif
                                @endif
                            @elseif ($event->registrationOpen() && ! $event->isFull())
                                <form method="POST" action="{{ route('registrations.store', $event) }}">
                                    @csrf
                                    <button class="px-btn px-btn-red !mx-0 !flex w-full !min-h-[60px] !text-4xl">Přijdu!</button>
                                </form>
                                @if ($event->deposit)
                                    <p class="mt-3 flex items-center justify-center gap-1.5 text-center text-xs text-muted"><x-px-icon name="coin" :size="14" />Zamkne se kauce {{ $event->deposit }} SLV. Vrátí se, když dorazíš.</p>
                                @endif
                            @else
                                <p class="px-line bg-canvas py-3.5 text-center text-sm font-semibold">{{ $event->isFull() ? 'Akce je plná' : 'Přihlašování je uzavřené' }}</p>
                            @endif
                        @endguest
                    </div>

                    <button type="button" x-data="{ ok: false }" @click="navigator.clipboard.writeText(window.location.href); ok = true; setTimeout(() => ok = false, 2000)"
                            class="px-line min-h-[44px] w-full text-sm font-semibold hover:bg-canvas">
                        <span x-show="!ok">Zkopírovat odkaz</span><span x-show="ok" x-cloak>Zkopírováno</span>
                    </button>
                </aside>
            </div>
        </div>
    </div>
</x-app-layout>
