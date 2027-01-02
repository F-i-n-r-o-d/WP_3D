<nav aria-label="Hlavní navigace">
    <a href="{{ url('/lyze') }}">Nabídka lyží</a>

    @guest
        <a href="{{ route('login') }}">Přihlásit se</a>
        <a href="{{ route('register') }}">Registrace</a>
    @else
        <a href="{{ route('dashboard') }}">Můj účet</a>
        @if (auth()->user()->role === 'admin')
            <a href="{{ route('admin.index') }}">Správa lyží</a>
        @endif
        <form method="post" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Odhlásit se</button>
        </form>
    @endguest
</nav>
