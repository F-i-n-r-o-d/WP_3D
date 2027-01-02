@extends('auth.layout')

@section('title', 'Můj účet')

@section('content')
    <h1>Můj účet</h1>
    <p>Přihlášený uživatel: {{ auth()->user()->name }}</p>
    <p>Role: {{ auth()->user()->role === 'admin' ? 'Správce' : 'Zákazník' }}</p>
@endsection
