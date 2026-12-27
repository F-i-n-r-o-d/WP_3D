<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <title>Zákazníci</title>
</head>
<body>
    <h1>Zákazníci</h1>

    @if (session('success'))
        <p>{{ session('success') }}</p>
    @endif

    <form method="GET" action="{{ route('customers.index') }}">
        <label for="search">Hledat podle jména nebo telefonu</label>
        <input id="search" name="search" value="{{ $search }}">
        <button type="submit">Hledat</button>
        <a href="{{ route('customers.index') }}">Zrušit hledání</a>
    </form>

    <p><a href="{{ route('customers.create') }}">Přidat zákazníka</a></p>

    @forelse ($customers as $customer)
        <article>
            <h2><a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a></h2>
            <p>Telefon: {{ $customer->phone }}</p>
            <p>E-mail: {{ $customer->email ?? 'Neuveden' }}</p>
            <a href="{{ route('customers.edit', $customer) }}">Upravit</a>

            <form method="POST" action="{{ route('customers.destroy', $customer) }}">
                @csrf
                @method('DELETE')
                <button type="submit">Smazat</button>
            </form>
        </article>
    @empty
        <p>Nebyli nalezeni žádní zákazníci.</p>
    @endforelse

    {{ $customers->links() }}

    <p><a href="{{ route('dashboard') }}">Zpět na hlavní stránku</a></p>
</body>
</html>