@extends('auth.layout')

@section('title', 'Upravit lyže')

@section('content')
    <h1>Upravit lyže</h1>
    <form method="post" action="{{ route('admin.skis.update', $ski) }}">
        @csrf
        @method('PUT')
        @include('auth.ski-fields')
        <button type="submit">Uložit změny</button>
    </form>
    <p><a href="{{ route('admin.index') }}">Zpět do správy lyží</a></p>
@endsection
