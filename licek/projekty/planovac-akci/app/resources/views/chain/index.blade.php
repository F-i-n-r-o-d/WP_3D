<x-app-layout>
    <x-slot name="header"><h2>Průzkumník řetězce</h2></x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">

            <div class="grid gap-6 lg:grid-cols-3">
                <section class="px-frame px-dither bg-sky2 p-6 sm:p-8 lg:col-span-2">
                    <p class="max-w-xl">Každý pohyb tokenů SLOVO je blok. Blok obsahuje hash předchozího bloku, takže kdyby někdo přepsal starý záznam, přestane řetězec sedět a ověření to odhalí.</p>
                    <form method="POST" action="{{ route('chain.verify') }}" class="mt-6">
                        @csrf
                        <button class="px-btn">Ověřit řetězec</button>
                    </form>
                </section>
                <div class="grid grid-cols-2 content-start gap-6 lg:grid-cols-1">
                    <section class="px-frame bg-white p-6">
                        <p class="text-xs font-semibold uppercase tracking-[0.12em] text-muted">Počet bloků</p>
                        <p class="font-pixel mt-1 text-5xl leading-none tabular-nums">{{ $total }}</p>
                    </section>
                    <section class="px-frame bg-white p-6">
                        <p class="text-xs font-semibold uppercase tracking-[0.12em] text-muted">Celkový objem</p>
                        <p class="font-pixel mt-1 text-5xl leading-none tabular-nums">{{ $volume }} <span class="text-3xl">SLV</span></p>
                    </section>
                </div>
            </div>

            @if ($result)
                <div role="status" class="px-frame px-flash mt-6 flex items-start gap-4 p-6 {{ $result['valid'] ? 'bg-mint' : 'bg-peach' }}">
                    @if ($result['valid'])
                        <x-px-icon name="check" :size="36" class="mt-1" />
                        <div>
                            <p class="font-pixel text-4xl leading-none">Řetězec je v pořádku</p>
                            <p class="mt-2">Zkontrolováno {{ $result['checked'] }} bloků, všechny hashe sedí a bloky na sebe navazují.</p>
                        </div>
                    @else
                        <div>
                            <p class="font-pixel text-4xl leading-none">Řetězec je porušený v bloku #{{ $result['broken_index'] }}</p>
                            <p class="mt-2">{{ $result['reason'] }} Před ním bylo v pořádku {{ $result['checked'] }} bloků.</p>
                        </div>
                    @endif
                </div>
            @endif

            {{-- Bloky jsou spojené svislou čárou jako články řetězu. --}}
            <ol class="mt-8">
                @forelse ($blocks as $block)
                    @php $broken = $result && ! $result['valid'] && $result['broken_index'] === $block->index; @endphp
                    <li>
                        @unless ($loop->first)
                            <div class="ml-9 h-5 w-1 {{ $broken ? 'bg-brand' : 'bg-ink' }}" aria-hidden="true"></div>
                        @endunless
                        <div x-data="{ open: {{ $broken ? 'true' : 'false' }} }" class="px-frame bg-white">
                            <button type="button" @click="open = !open" :aria-expanded="open" class="flex w-full items-center gap-4 p-4 text-left hover:bg-canvas">
                                <span class="font-pixel px-line flex h-12 min-w-14 shrink-0 items-center justify-center px-2 text-3xl leading-none tabular-nums {{ $broken ? 'bg-brand text-[#FFFDF6]' : 'bg-lilac' }}">#{{ $block->index }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold">{{ $block->typeLabel() }}</span>
                                    <span class="block truncate text-sm text-muted">
                                        {{ $block->from?->name ?? ($block->from_user_id ? 'smazaný účet' : 'Systém') }}
                                        <span class="px-1">→</span>
                                        {{ $block->to?->name ?? ($block->to_user_id ? 'smazaný účet' : ($block->type === 'deposit_forfeit' ? 'Bank akce' : 'Úschova')) }}
                                        @if ($block->event) · {{ $block->event->title }} @elseif ($block->event_id) · smazaná akce @endif
                                    </span>
                                </span>
                                <span class="text-right">
                                    <span class="font-pixel block text-3xl leading-none tabular-nums">{{ $block->amount }} SLV</span>
                                    <span class="mt-1 block text-xs text-muted">{{ $block->created_at->format('j. n. Y H:i') }}</span>
                                </span>
                            </button>
                            <dl x-show="open" x-cloak class="grid gap-3 border-t-2 border-dotted border-ink/30 bg-canvas p-4 text-sm">
                                <div class="grid gap-1 sm:grid-cols-[9rem_1fr]">
                                    <dt class="font-semibold text-muted">Hash bloku</dt>
                                    <dd class="break-all font-mono text-xs">{{ $block->hash }}</dd>
                                </div>
                                <div class="grid gap-1 sm:grid-cols-[9rem_1fr]">
                                    <dt class="font-semibold text-muted">Předchozí hash</dt>
                                    <dd class="break-all font-mono text-xs">{{ $block->prev_hash }}</dd>
                                </div>
                                @if ($broken)
                                    <div class="grid gap-1 sm:grid-cols-[9rem_1fr]">
                                        <dt class="px-error mt-0">Přepočítaný hash</dt>
                                        <dd class="px-error mt-0 break-all font-mono text-xs">{{ $block->recomputeHash() }}</dd>
                                    </div>
                                @endif
                                <div class="grid gap-1 sm:grid-cols-[9rem_1fr]">
                                    <dt class="font-semibold text-muted">Od / komu</dt>
                                    <dd class="break-all font-mono text-xs">{{ $block->from?->wallet_address ?? 'systém' }} → {{ $block->to?->wallet_address ?? 'úschova' }}</dd>
                                </div>
                            </dl>
                        </div>
                    </li>
                @empty
                    <li class="px-frame bg-white p-12 text-center">
                        <p class="font-pixel text-4xl">Řetězec je zatím prázdný</p>
                    </li>
                @endforelse
            </ol>

            <div class="mt-8">{{ $blocks->links() }}</div>
        </div>
    </div>
</x-app-layout>
