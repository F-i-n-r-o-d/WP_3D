@extends('layouts.app')

@section('title', 'Upravit vozidlo')

@section('content')
    <div class="page-heading">
        <h1>Upravit vozidlo</h1>
    </div>

    @include('vehicles.form')
@endsection