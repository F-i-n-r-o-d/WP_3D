<x-app-layout>
    <x-slot name="header"><h2 class="text-3xl font-extrabold tracking-tight">Průzkumník řetězce</h2></x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">

            <div class="grid gap-5 lg:grid-cols-3">
                <div class="rounded-4xl bg-sky2 p-7 lg:col-span-2">
                    <p class="max-w-xl text-ink/80">Každý pohyb tokenů SLOVO je blok. Blok obsahuje hash předchozího bloku, takže kdyby někdo přepsal starý záznam, přestane řetězec sedět a ověření to odhalí.</p>
                    <form method="POST" action="{{ route('chain.verify') }}" class="mt-6">
                        @csrf
                        <button class="rounded-full bg-ink px-6 py-3 text-sm font-bold text-white transition hover:bg-black">Ověřit řetězec</button>
                    </form>
                </div>
                <div class="grid grid-cols-2 gap-5 lg:grid-cols-1">
                    <div class="rounded-4xl bg-white p-6">
                        <p class="text-sm font-semibold text-gray-500">Počet bloků</p>
                        <p class="mt-1 text-3xl font-extrabold text-ink">{{ $total }}</p>
                    </div>
                    <div class="rounded-4xl bg-white p-6">
                        <p class="text-sm font-semibold text-gray-500">Celkový objem</p>
                        <p class="mt-1 text-3xl font-extrabold text-ink">{{ $volume }} <span class="text-base text-gray-500">SLV</span></p>
                    </div>
                </div>
            </div>

            @if ($result)
                <div class="mt-5 rounded-4xl p-6 {{ $result['valid'] ? 'bg-mint' : 'bg-peach' }}">
                    @if ($result['valid'])
                        <p class="text-lg font-extrabold text-ink">Řetězec je v pořádku</p>
                        <p class="mt-1 text-ink/70">Zkontrolováno {{ $result['checked'] }} bloků, všechny hashe sedí a bloky na sebe navazují.</p>
                    @else
                        <p class="text-lg font-extrabold text-ink">Řetězec je porušený v bloku #{{ $result['broken_index'] }}</p>
                        <p class="mt-1 text-ink/70">{{ $result['reason'] }} Před ním bylo v pořádku {{ $result['checked'] }} bloků.</p>
                    @endif
                </div>
            @endif

            <div class="mt-5 space-y-3">
                @forelse ($blocks as $block)
                    @php $broken = $result && ! $result['valid'] && $result['broken_index'] === $block->index; @endphp
                    <div x-data="{ open: {{ $broken ? 'true' : 'false' }} }" class="rounded-3xl bg-white p-5 {{ $broken ? 'ring-2 ring-red-400' : '' }}">
                        <button type="button" @click="open = !open" class="flex w-full items-center gap-4 text-left">
                            <span class="flex h-11 min-w-11 shrink-0 items-center justify-center rounded-full px-3 text-sm font-extrabold {{ $broken ? 'bg-peach' : 'bg-lilac' }}">#{{ $block->index }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-ink">{{ $block->typeLabel() }}</p>
                                <p class="truncate text-sm text-gray-500">
                                    {{ $block->from?->name ?? ($block->from_user_id ? 'smazaný účet' : 'Systém') }}
                                    <span class="px-1 text-gray-300">→</span>
                                    {{ $block->to?->name ?? ($block->to_user_id ? 'smazaný účet' : ($block->type === 'deposit_forfeit' ? 'Bank akce' : 'Úschova')) }}
                                    @if ($block->event) · {{ $block->event->title }} @endif
                                </p>
                            </div>
                            <div class="text-right">
                                <p class="font-extrabold text-ink">{{ $block->amount }} SLV</p>
                                <p class="text-xs text-gray-400">{{ $block->created_at->format('j. n. Y H:i') }}</p>
                            </div>
                        </button>
                        <dl x-show="open" x-cloak class="mt-4 grid gap-2 rounded-2xl bg-canvas p-4 text-sm">
                            <div class="grid gap-1 sm:grid-cols-[9rem_1fr]">
                                <dt class="font-semibold text-gray-500">Hash bloku</dt>
                                <dd class="break-all font-mono text-xs text-ink">{{ $block->hash }}</dd>
                            </div>
                            <div class="grid gap-1 sm:grid-cols-[9rem_1fr]">
                                <dt class="font-semibold text-gray-500">Předchozí hash</dt>
                                <dd class="break-all font-mono text-xs text-ink">{{ $block->prev_hash }}</dd>
                            </div>
                            @if ($broken)
                                <div class="grid gap-1 sm:grid-cols-[9rem_1fr]">
                                    <dt class="font-semibold text-red-600">Přepočítaný hash</dt>
                                    <dd class="break-all font-mono text-xs text-red-600">{{ $block->recomputeHash() }}</dd>
                                </div>
                            @endif
                            <div class="grid gap-1 sm:grid-cols-[9rem_1fr]">
                                <dt class="font-semibold text-gray-500">Od / komu</dt>
                                <dd class="font-mono text-xs text-ink">{{ $block->from?->wallet_address ?? 'systém' }} → {{ $block->to?->wallet_address ?? 'úschova' }}</dd>
                            </div>
                        </dl>
                    </div>
                @empty
                    <p class="rounded-3xl bg-white p-6 text-gray-600">Řetězec je zatím prázdný.</p>
                @endforelse
            </div>

            <div class="mt-6">{{ $blocks->links() }}</div>
        </div>
    </div>
</x-app-layout>
