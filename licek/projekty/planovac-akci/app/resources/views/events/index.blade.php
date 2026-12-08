@php
    $weekdays = ['Ne', 'Po', 'Út', 'St', 'Čt', 'Pá', 'So'];
    $featured = $events->getCollection()->first(fn ($e) => $e->status === 'pending' && $e->missingCount() > 0 && ! $e->isFull());
@endphp
<x-app-layout>
    <div class="py-8">
        <div class="mx-auto max-w-6xl space-y-8 px-4 sm:px-6 lg:px-8">
            @include('partials.flash')

            {{-- Pozdrav --}}
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-2xl font-extrabold tracking-tight">Ahoj{{ auth()->check() ? ', '.auth()->user()->name : '' }}</p>
                    <p class="text-sm text-ink/50">Dnes {{ now()->format('j. n. Y') }} · {{ $stats['events'] }} akcí před námi</p>
                </div>
                @auth
                    <a href="{{ route('events.create') }}" class="flex h-12 items-center gap-2 rounded-full bg-ink px-5 text-sm font-bold text-white transition hover:bg-ink/80">
                        <span class="text-lg leading-none">+</span> Nová akce
                    </a>
                @else
                    <a href="{{ route('register') }}" class="flex h-12 items-center rounded-full bg-ink px-5 text-sm font-bold text-white">Začít · 100 SLV na start</a>
                @endauth
            </div>

            {{-- Velká karta „výzva“ --}}
            <div class="grid gap-4 lg:grid-cols-3">
                <div class="relative overflow-hidden rounded-4xl bg-lilac p-7 lg:col-span-2">
                    <div class="pointer-events-none absolute -right-10 -top-10 h-48 w-48 rounded-full bg-white/30"></div>
                    <div class="pointer-events-none absolute -bottom-16 right-24 h-40 w-40 rounded-full bg-lemon/70"></div>
                    <div class="relative">
                        @if ($featured)
                            <p class="text-sm font-semibold text-ink/60">Výzva dne</p>
                            <h1 class="mt-1 max-w-md text-4xl font-extrabold leading-[1.05] tracking-tight">Chybí jen {{ $featured->missingCount() }} {{ $featured->missingCount() === 1 ? 'člověk' : 'lidi' }} na {{ $featured->title }}</h1>
                            <p class="mt-3 text-sm text-ink/60">{{ $featured->starts_at->format('j. n. H:i') }} · {{ $featured->location }}</p>
                            <a href="{{ route('events.show', $featured) }}" class="mt-6 inline-flex items-center gap-2 rounded-full bg-ink px-5 py-3 text-sm font-bold text-white">Přidat se <span aria-hidden="true">→</span></a>
                        @else
                            <p class="text-sm font-semibold text-ink/60">Přijdu!</p>
                            <h1 class="mt-1 max-w-md text-4xl font-extrabold leading-[1.05] tracking-tight">Akce, kde dané slovo něco stojí</h1>
                            <p class="mt-3 max-w-sm text-sm text-ink/60">Slož kauci ve SLOVO a přijď. Kdo dorazí, dostane ji zpět i s podílem těch, co nepřišli.</p>
                        @endif
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-1">
                    <div class="rounded-4xl bg-lemon p-6">
                        <p class="text-4xl font-extrabold">{{ $stats['people'] }}</p>
                        <p class="text-sm font-medium text-ink/60">lidí přihlášených na akce</p>
                    </div>
                    <div class="rounded-4xl bg-white p-6">
                        <p class="text-4xl font-extrabold">{{ $stats['confirmed'] }}</p>
                        <p class="text-sm font-medium text-ink/60">potvrzených akcí</p>
                    </div>
                </div>
            </div>

            {{-- Pás dnů --}}
            <div class="flex gap-2 overflow-x-auto pb-1">
                <a href="{{ route('events.index') }}" class="flex min-w-[4.5rem] flex-col items-center justify-center rounded-3xl px-3 py-3 text-sm font-bold transition {{ ! $day ? 'bg-ink text-white' : 'bg-white hover:bg-white/60' }}">Vše</a>
                @foreach ($days as $d)
                    <a href="{{ route('events.index', ['day' => $d['key']]) }}"
                       class="flex min-w-[4.5rem] flex-col items-center rounded-3xl px-3 py-3 transition {{ $day === $d['key'] ? 'bg-ink text-white' : 'bg-white hover:bg-white/60' }}">
                        <span class="text-xs font-medium opacity-60">{{ $weekdays[$d['date']->dayOfWeek] }}</span>
                        <span class="text-lg font-extrabold">{{ $d['date']->format('j') }}</span>
                        <span class="mt-0.5 h-1.5 w-1.5 rounded-full {{ $d['count'] ? ($day === $d['key'] ? 'bg-lemon' : 'bg-ink') : 'bg-transparent' }}"></span>
                    </a>
                @endforeach
            </div>

            {{-- Filtry + hledání --}}
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <h2 class="text-2xl font-extrabold tracking-tight">{{ $day ? 'Akce '.\Carbon\Carbon::parse($day)->format('j. n.') : 'Nadcházející akce' }}</h2>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach (['all' => 'Vše', 'week' => 'Tento týden', 'free' => 'Volná místa', 'nodeposit' => 'Bez kauce'] as $key => $label)
                        <a href="{{ route('events.index', array_filter(['filter' => $key === 'all' ? null : $key, 'q' => $search ?: null, 'day' => $day])) }}"
                           class="rounded-full px-4 py-2 text-sm font-semibold transition {{ $filter === $key ? 'bg-ink text-white' : 'bg-white text-ink/70 hover:text-ink' }}">{{ $label }}</a>
                    @endforeach
                    <form method="GET" class="flex">
                        @if ($filter !== 'all') <input type="hidden" name="filter" value="{{ $filter }}"> @endif
                        @if ($day) <input type="hidden" name="day" value="{{ $day }}"> @endif
                        <input type="search" name="q" value="{{ $search }}" placeholder="Hledat…" class="w-40 rounded-full border-0 bg-white px-4 py-2 text-sm shadow-none focus:ring-2 focus:ring-ink">
                    </form>
                </div>
            </div>

            @if ($events->isEmpty())
                <div class="rounded-4xl bg-white p-12 text-center">
                    <p class="text-lg font-bold">Nic tu není</p>
                    <p class="mt-1 text-sm text-ink/50">Zkus jiný den nebo filtr, nebo @auth <a class="font-bold text-ink underline" href="{{ route('events.create') }}">vytvoř vlastní akci</a>@else se <a class="font-bold text-ink underline" href="{{ route('register') }}">zaregistruj</a>@endauth.</p>
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($events as $event)
                        @include('events._card')
                    @endforeach
                </div>
                <div>{{ $events->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
