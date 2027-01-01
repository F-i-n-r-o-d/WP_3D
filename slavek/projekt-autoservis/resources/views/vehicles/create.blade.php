@extends('layouts.app')

@section('title', 'Přidat vozidlo')

@section('content')
    <div class="page-heading">
        <h1>Přidat vozidlo</h1>
    </div>

    @include('vehicles.form')
@endsection