@php
    $links = [['events.index', 'Akce'], ['chain.index', 'Řetězec']];
    if (auth()->check()) {
        array_splice($links, 1, 0, [['events.mine', 'Moje akce'], ['registrations.mine', 'Přihlášky']]);
        if (auth()->user()->isAdmin()) {
            $links[] = ['admin.users.index', 'Admin'];
        }
    }
@endphp
<nav x-data="{ open: false }" class="pt-5">
    <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
        <div class="px-frame flex min-h-[64px] items-center justify-between gap-4 bg-white px-4">
            <div class="flex items-center gap-6">
                <a href="{{ route('events.index') }}" class="font-pixel flex items-center gap-2.5 text-4xl leading-none text-ink">
                    <x-px-icon name="logo" :size="36" />Přijdu!
                </a>
                <div class="hidden items-center gap-1 md:flex">
                    @foreach ($links as [$route, $label])
                        <x-nav-link :href="route($route)" :active="request()->routeIs($route)">{{ $label }}</x-nav-link>
                    @endforeach
                </div>
            </div>

            <div class="hidden items-center gap-2.5 md:flex">
                @auth
                    <a href="{{ route('wallet.index') }}" data-balance title="Peněženka"
                       class="font-pixel px-line flex min-h-[44px] items-center gap-2 px-3 text-[26px] leading-none tabular-nums {{ request()->routeIs('wallet.index') ? 'bg-ink text-white' : 'text-ink hover:bg-canvas' }}">
                        <x-px-icon name="coin" :size="22" />{{ Auth::user()->balance }} SLV
                    </a>
                @endauth
                <button type="button" x-data="nightMode" @click="toggle()" :aria-pressed="night.toString()" aria-label="Přepnout denní a noční režim"
                        class="px-line flex h-11 w-11 items-center justify-center text-ink hover:bg-canvas">
                    <span x-show="!night"><x-px-icon name="moon" :size="24" /></span>
                    <span x-show="night" x-cloak><x-px-icon name="sun" :size="24" /></span>
                </button>
                @auth
                    <x-dropdown align="right" width="48">
                        <x-slot name="trigger">
                            <button class="font-pixel px-line flex h-11 w-11 items-center justify-center bg-coin text-[32px] leading-none text-[#1E1B3A]" aria-label="Účet: {{ Auth::user()->name }}">{{ mb_substr(Auth::user()->name, 0, 1) }}</button>
                        </x-slot>
                        <x-slot name="content">
                            <div class="border-b-2 border-ink px-4 py-2 text-sm font-semibold text-ink">{{ Auth::user()->name }}</div>
                            <x-dropdown-link :href="route('wallet.index')">Peněženka</x-dropdown-link>
                            <x-dropdown-link :href="route('profile.edit')">Profil</x-dropdown-link>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">Odhlásit se</x-dropdown-link>
                            </form>
                        </x-slot>
                    </x-dropdown>
                @else
                    <a href="{{ route('login') }}" class="px-3 text-sm font-semibold text-ink underline">Přihlásit</a>
                    <a href="{{ route('register') }}" class="px-btn px-btn-sm px-btn-red">Registrace</a>
                @endauth
            </div>

            <button @click="open = ! open" class="px-line flex h-11 w-11 items-center justify-center text-ink md:hidden" aria-label="Menu" :aria-expanded="open.toString()">
                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                    <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="square" stroke-width="3" d="M4 6h16M4 12h16M4 18h16" />
                    <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="square" stroke-width="3" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div :class="{'block': open, 'hidden': ! open}" class="px-frame mt-3 hidden bg-white p-2 md:hidden">
            @foreach ($links as [$route, $label])
                <x-responsive-nav-link :href="route($route)" :active="request()->routeIs($route)">{{ $label }}</x-responsive-nav-link>
            @endforeach
            <div class="mt-2 border-t-2 border-ink pt-2">
                @auth
                    <x-responsive-nav-link :href="route('wallet.index')">Peněženka ({{ Auth::user()->balance }} SLV)</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('profile.edit')">Profil ({{ Auth::user()->name }})</x-responsive-nav-link>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-responsive-nav-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">Odhlásit se</x-responsive-nav-link>
                    </form>
                @else
                    <x-responsive-nav-link :href="route('login')">Přihlásit</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('register')">Registrace</x-responsive-nav-link>
                @endauth
            </div>
        </div>
    </div>
</nav>
