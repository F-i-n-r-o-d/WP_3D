@extends('layouts.app')

@section('title', 'Detail zákazníka')

@section('content')
<div class="page-heading">
    <div><h1>{{ $customer->name }}</h1><p class="muted">Kontaktní údaje zákazníka</p></div>
    <a class="button" href="{{ route('customers.edit', $customer) }}">Upravit</a>
</div>

<div class="card">
    <p><strong>Telefon:</strong> {{ $customer->phone }}</p>
    <p><strong>E-mail:</strong> {{ $customer->email ?? 'Neuveden' }}</p>
</div>

<h2>Vozidla zákazníka</h2>
@forelse ($customer->vehicles as $vehicle)
    <p>
        <a href="{{ route('vehicles.show', $vehicle) }}">
            {{ $vehicle->spz }} — {{ $vehicle->car_model }}
        </a>
    </p>
@empty
    <p class="muted">Zákazník zatím nemá evidovaná vozidla.</p>
@endforelse

<p><a href="{{ route('customers.index') }}">Zpět na zákazníky</a></p>
@endsection