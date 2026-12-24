<x-app-layout>
    <x-slot name="header"><h2>Peněženka</h2></x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            @include('partials.flash')

            <div class="grid gap-6 lg:grid-cols-3">
                {{-- Zůstatek --}}
                <section class="px-frame bg-white lg:col-span-2">
                    <div class="px-dither flex items-center gap-5 bg-lemon p-6 shadow-[inset_0_-4px_0_0_rgb(var(--c-ink))] sm:p-8">
                        <x-px-icon name="coin" :size="72" />
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.12em]">Volný zůstatek</p>
                            <p class="font-pixel text-8xl leading-[0.85] tabular-nums">{{ $user->balance }} <span class="text-4xl">SLV</span></p>
                        </div>
                    </div>
                    <div x-data="{ copied: false }" class="flex flex-wrap items-center gap-3 p-6 sm:px-8">
                        <span class="text-sm text-muted">Adresa</span>
                        <code class="px-line bg-canvas px-3 py-2 font-mono text-sm">{{ $user->wallet_address }}</code>
                        <button type="button" class="px-btn px-btn-sm px-btn-ghost"
                                @click="navigator.clipboard.writeText('{{ $user->wallet_address }}'); copied = true; setTimeout(() => copied = false, 1500)">
                            <span x-show="!copied">Kopírovat</span><span x-show="copied" x-cloak>Zkopírováno</span>
                        </button>
                    </div>
                </section>

                {{-- Zamčeno a součty --}}
                <div class="grid content-start gap-6">
                    <section class="px-frame bg-white p-6">
                        <p class="text-xs font-semibold uppercase tracking-[0.12em] text-muted">Zamčeno v kaucích</p>
                        <p class="font-pixel mt-1 text-5xl leading-none tabular-nums">{{ $locked }} SLV</p>
                        <p class="mt-2 text-sm text-muted">Vrátí se ti, když na akci přijdeš nebo se včas odhlásíš.</p>
                    </section>
                    <div class="grid grid-cols-2 gap-6">
                        <section class="px-frame bg-mint p-5">
                            <p class="text-xs font-semibold uppercase tracking-[0.12em]">Přijato</p>
                            <p class="font-pixel mt-1 text-4xl leading-none tabular-nums">+{{ $received }}</p>
                        </section>
                        <section class="px-frame bg-peach p-5">
                            <p class="text-xs font-semibold uppercase tracking-[0.12em]">Odesláno</p>
                            <p class="font-pixel mt-1 text-4xl leading-none tabular-nums">{{ $sent > 0 ? '−'.$sent : 0 }}</p>
                        </section>
                    </div>
                </div>
            </div>

            {{-- Historie --}}
            <section class="px-frame mt-8 bg-white p-6 sm:p-8">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-4xl">Historie pohybů</h2>
                    <a href="{{ route('chain.index') }}" class="text-sm font-semibold underline">Celý řetězec</a>
                </div>

                @if ($blocks->isEmpty())
                    <p class="mt-6 text-muted">Zatím tu nic není.</p>
                @else
                    <ul class="mt-3">
                        @foreach ($blocks as $block)
                            @php
                                $incoming = $block->to_user_id === $user->id;
                                $note = $block->type === 'deposit_forfeit'; // jen záznam, zůstatek se nemění
                            @endphp
                            <li class="flex items-center gap-4 border-b-2 border-dotted border-ink/30 py-4 last:border-0">
                                <span class="font-pixel px-line flex h-11 w-11 shrink-0 items-center justify-center text-4xl leading-none {{ $note ? 'bg-empty' : ($incoming ? 'bg-mint' : 'bg-peach') }}" aria-hidden="true">{{ $note ? '×' : ($incoming ? '+' : '−') }}</span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold">{{ $block->typeLabel() }}</p>
                                    <p class="truncate text-sm text-muted">
                                        @if ($block->event)
                                            <a class="underline" href="{{ route('events.show', $block->event) }}">{{ $block->event->title }}</a> ·
                                        @elseif ($block->event_id)
                                            smazaná akce ·
                                        @endif
                                        {{ $block->created_at->format('j. n. Y H:i') }} · blok #{{ $block->index }}
                                    </p>
                                </div>
                                <div class="text-right">
                                    @if ($note)
                                        <p class="text-sm font-semibold text-muted">zamčených {{ $block->amount }} SLV se nevrátí</p>
                                    @else
                                        <p class="font-pixel text-3xl leading-none tabular-nums {{ $incoming ? 'text-ok' : 'text-ink' }}">{{ $incoming ? '+' : '−' }}{{ $block->amount }} SLV</p>
                                    @endif
                                    <p class="mt-1 font-mono text-xs text-muted" title="{{ $block->hash }}">{{ substr($block->hash, 0, 10) }}…</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-6">{{ $blocks->links() }}</div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
