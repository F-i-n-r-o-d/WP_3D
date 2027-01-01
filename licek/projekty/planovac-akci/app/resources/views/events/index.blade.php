<x-app-layout>
    <div class="pb-12">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="pt-6">@include('partials.flash')</div>

            {{-- Úvod: nadpis, jedna věta, jedno tlačítko --}}
            <header class="py-12 text-center sm:py-16">
                <h1 class="text-6xl sm:text-8xl lg:text-[112px]" x-data="typewriter('slovo?')" x-init="start()">
                    Kam dáš dnes <span class="text-brand" x-text="shown">slovo?</span><span class="px-cursor" aria-hidden="true"></span>
                </h1>
                <p class="mx-auto mb-6 mt-5 max-w-[44ch] text-lg text-muted">Přihlas se a slož kauci. Když dorazíš, vrátí se ti.</p>
                @auth
                    <a href="{{ route('events.create') }}" class="px-btn px-btn-red">Vytvořit akci</a>
                @else
                    <a href="{{ route('register') }}" class="px-btn px-btn-red">Začít se 100 SLV</a>
                @endauth
            </header>

            {{-- Tvoje další akce --}}
            @if ($next)
                <a href="{{ route('events.show', $next) }}" class="px-frame flex flex-wrap items-center justify-between gap-x-6 gap-y-2 bg-panel px-5 py-3.5 text-white hover:brightness-110">
                    <span class="flex flex-wrap items-center gap-x-4 gap-y-1">
                        <span class="text-xs font-semibold uppercase tracking-[0.12em] text-[#BDB7E0]">Tvoje další akce</span>
                        <span class="font-pixel text-3xl leading-none text-[#FFFDF6]">{{ $next->title }}</span>
                    </span>
                    <span class="flex items-center gap-4">
                        @if ($next->hasStarted())
                            <span class="font-pixel text-3xl leading-none text-coin">právě probíhá</span>
                        @else
                            <span class="text-xs font-semibold uppercase tracking-[0.12em] text-[#BDB7E0]">začíná za</span>
                            <span class="font-pixel text-3xl leading-none tabular-nums text-coin" x-data="countdown('{{ $next->starts_at->toIso8601String() }}')" x-init="start()" x-text="text">…</span>
                        @endif
                    </span>
                </a>
            @endif

            {{-- Nadpis seznamu, filtry, hledání --}}
            <div class="mb-5 mt-14 flex flex-wrap items-center justify-between gap-4">
                <h2 class="text-5xl">{{ $day ? 'Akce '.\Carbon\Carbon::parse($day)->format('j. n.') : 'Nadcházející akce' }}</h2>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach (['all' => 'Vše', 'week' => 'Tento týden', 'free' => 'Volná místa', 'nodeposit' => 'Bez kauce'] as $key => $label)
                        <a href="{{ route('events.index', array_filter(['filter' => $key === 'all' ? null : $key, 'q' => $search ?: null, 'day' => $day])) }}"
                           @if ($filter === $key) aria-current="true" @endif
                           class="px-line inline-flex min-h-[44px] items-center px-3.5 text-sm font-semibold {{ $filter === $key ? 'bg-ink text-white' : 'bg-white text-ink hover:bg-canvas' }}">{{ $label }}</a>
                    @endforeach
                    <form method="GET" role="search">
                        @if ($filter !== 'all') <input type="hidden" name="filter" value="{{ $filter }}"> @endif
                        @if ($day) <input type="hidden" name="day" value="{{ $day }}"> @endif
                        <label for="q" class="sr-only">Hledat akci</label>
                        <input id="q" type="search" name="q" value="{{ $search }}" placeholder="Hledat…" class="px-input w-40 text-sm">
                    </form>
                </div>
            </div>

            @if ($events->isEmpty())
                <div class="px-frame bg-white p-12 text-center">
                    <p class="font-pixel text-4xl">Nic tu není</p>
                    <p class="mt-2 text-sm text-muted">Zkus jiný filtr, nebo @auth <a class="font-semibold text-ink underline" href="{{ route('events.create') }}">vytvoř vlastní akci</a>@else se <a class="font-semibold text-ink underline" href="{{ route('register') }}">zaregistruj</a>@endauth.</p>
                </div>
            @else
                <div class="grid gap-7 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($events as $event)
                        @include('events._card', ['n' => $loop->index])
                    @endforeach
                </div>
                <div class="mt-8">{{ $events->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
