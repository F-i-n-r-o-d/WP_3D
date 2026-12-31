
@extends('layouts.app')

@section('title', 'Autoservis')

@section('content')
<div class="page-heading">
    <div>
        <h1>Autoservis</h1>
        <p class="muted">Přihlášený uživatel: {{ auth()->user()->name }}</p>
    </div>
</div>

<div class="card">
    <p>Evidence zákazníků autoservisu.</p>
    <a class="button" href="{{ route('customers.index') }}">Otevřít zákazníky</a>
</div>
@endsection