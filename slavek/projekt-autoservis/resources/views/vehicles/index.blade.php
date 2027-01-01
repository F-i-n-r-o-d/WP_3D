@extends('layouts.app')
@section('title', 'Vozidla')
@section('content')
<div class="page-heading">
    <div><h1>Vozidla</h1><p class="muted">Evidence aut a jejich majitelů.</p></div>
    <a class="button" href="{{ route('vehicles.create') }}">Přidat vozidlo</a>
</div>

<form class="filter-row" method="GET" action="{{ route('vehicles.index') }}">
    <input name="search" value="{{ $search }}" placeholder="Hledat podle SPZ">
    <button type="submit">Hledat</button>
    <a href="{{ route('vehicles.index') }}">Zrušit filtr</a>
</form>

<div class="card table-wrap">
<table>
    <thead><tr><th>SPZ</th><th>Model</th><th>Majitel</th><th></th></tr></thead>
    <tbody>
    @forelse ($vehicles as $vehicle)
        <tr>
            <td><a href="{{ route('vehicles.show', $vehicle) }}"><strong>{{ $vehicle->spz }}</strong></a></td>
            <td>{{ $vehicle->car_model }}</td>
            <td><a href="{{ route('customers.show', $vehicle->customer) }}">{{ $vehicle->customer->name }}</a></td>
            <td class="actions">
                <a href="{{ route('vehicles.edit', $vehicle) }}">Upravit</a>
                <form method="POST" action="{{ route('vehicles.destroy', $vehicle) }}">
                    @csrf @method('DELETE')
                    <button class="button-quiet" type="submit">Smazat</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="4">Žádná vozidla nebyla nalezena.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
{{ $vehicles->links() }}
@endsection