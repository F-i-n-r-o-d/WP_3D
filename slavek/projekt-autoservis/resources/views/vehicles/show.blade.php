@extends('layouts.app')
@section('title', 'Detail vozidla')
@section('content')
<div class="page-heading">
    <div><h1>{{ $vehicle->spz }}</h1><p class="muted">{{ $vehicle->car_model }}</p></div>
    <a class="button" href="{{ route('vehicles.edit', $vehicle) }}">Upravit</a>
</div>

<div class="card">
    <p><strong>Majitel:</strong>
        <a href="{{ route('customers.show', $vehicle->customer) }}">{{ $vehicle->customer->name }}</a>
    </p>
    <p><strong>Telefon:</strong> {{ $vehicle->customer->phone }}</p>
</div>
@endsection