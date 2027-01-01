@extends('layouts.app')

@section('content')
    <h1>Přidat výdaj</h1>

    @if ($categories->isEmpty())
        <div class="alert alert-warning">
            Nemáš žádnou kategorii. Nejdřív si nějakou <a href="{{ route('categories.create') }}">vytvoř</a>.
        </div>
    @endif

    <form method="POST" action="{{ route('expenses.store') }}">
        @csrf

        @include('expenses._form')

        <button type="submit" class="btn btn-primary">Uložit</button>
        <a href="{{ route('expenses.index') }}" class="btn btn-secondary">Zpět</a>
    </form>
@endsection
