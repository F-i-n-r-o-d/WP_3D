@extends('layouts.app')

@section('title', 'Správa')

@section('content')
    <h1>Správa</h1>
    <nav class="head-actions admin-tabs" aria-label="Sekce správy">
        @foreach (['users' => 'Účty', 'tracks' => 'Tratě', 'runs' => 'Tréninky'] as $tab => $label)
            <a class="ghost-button" href="{{ route('admin.'.$tab) }}"
                @if (request()->routeIs('admin.'.$tab)) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @yield('admin')
@endsection
