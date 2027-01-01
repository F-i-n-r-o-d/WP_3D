@extends('layouts.app')

@section('content')
    <h1>Upravit výdaj</h1>

    <form method="POST" action="{{ route('expenses.update', $expense) }}">
        @csrf
        @method('PUT')

        @include('expenses._form')

        <button type="submit" class="btn btn-primary">Uložit změny</button>
        <a href="{{ route('expenses.index') }}" class="btn btn-secondary">Zpět</a>
    </form>
@endsection
