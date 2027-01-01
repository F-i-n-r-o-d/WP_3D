@extends('layouts.app')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="mb-0">Moje výdaje</h1>
        <a href="{{ route('expenses.create') }}" class="btn btn-primary">+ Přidat výdaj</a>
    </div>

    @if ($expenses->isEmpty())
        <p>Zatím nemáš žádné výdaje.</p>
    @else
        <div class="table-responsive">
            <table class="table table-striped bg-white">
                <thead>
                    <tr>
                        <th>Datum</th>
                        <th>Kategorie</th>
                        <th>Poznámka</th>
                        <th class="text-end">Částka</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($expenses as $expense)
                        <tr>
                            <td>{{ $expense->date->format('d.m.Y') }}</td>
                            <td>
                                {{ $expense->category->name }}
                                @if ($expense->subcategory)
                                    / {{ $expense->subcategory->name }}
                                @endif
                            </td>
                            <td>{{ $expense->note }}</td>
                            <td class="text-end text-nowrap">{{ number_format($expense->amount, 2, ',', ' ') }} Kč</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('expenses.edit', $expense) }}" class="btn btn-sm btn-outline-primary">Upravit</a>
                                <form method="POST" action="{{ route('expenses.destroy', $expense) }}" class="d-inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Opravdu smazat tento výdaj?')">Smazat</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
