@extends('layouts.app')

@section('title', 'Zákazníci')

@section('content')
<div class="page-heading">
    <div>
        <h1>Zákazníci</h1>
        <p class="muted">Evidence klientů autoservisu.</p>
    </div>
    <a class="button" href="{{ route('customers.create') }}">Přidat zákazníka</a>
</div>

<form class="filter-row" method="GET" action="{{ route('customers.index') }}">
    <input name="search" value="{{ $search }}" placeholder="Hledat podle jména nebo telefonu">
    <button type="submit">Hledat</button>
    <a href="{{ route('customers.index') }}">Zrušit filtr</a>
</form>

<div class="card table-wrap">
<table>
    <thead>
        <tr><th>Jméno</th><th>Telefon</th><th>E-mail</th><th></th></tr>
    </thead>
    <tbody>
    @forelse ($customers as $customer)
        <tr>
            <td><a href="{{ route('customers.show', $customer) }}"><strong>{{ $customer->name }}</strong></a></td>
            <td>{{ $customer->phone }}</td>
            <td>{{ $customer->email ?? 'Neuveden' }}</td>
            <td class="actions">
                <a href="{{ route('customers.edit', $customer) }}">Upravit</a>
                <form method="POST" action="{{ route('customers.destroy', $customer) }}">
                    @csrf
                    @method('DELETE')
                    <button class="button-quiet" type="submit">Smazat</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="4">Žádní zákazníci nebyli nalezeni.</td></tr>
    @endforelse
    </tbody>
</table>
</div>

<div>{{ $customers->links() }}</div>
@endsection