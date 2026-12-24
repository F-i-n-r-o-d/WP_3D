@extends('layouts.app')

@section('content')
    <h1>Přidat výdaj</h1>

    <form method="POST" action="{{ route('expenses.store') }}">
        @csrf

        @include('expenses._form')

        <button type="submit" class="btn btn-primary">Uložit</button>
        <a href="{{ route('expenses.index') }}" class="btn btn-secondary">Zpět</a>
    </form>
@endsection
