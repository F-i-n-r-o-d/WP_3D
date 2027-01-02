@extends('auth.layout')

@section('title', 'Správa lyží')

@section('content')
    <h1>Správa lyží</h1>

    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif

    <h2>Přidat lyže</h2>
    <form method="post" action="{{ route('admin.skis.store') }}">
        @csrf
        @include('auth.ski-fields')
        <button type="submit">Přidat lyže</button>
    </form>

    <h2>Všechny páry</h2>
    @forelse ($skis as $pair)
        <article>
            <h3>{{ $pair->name }}</h3>
            <p>{{ $pair->type }} · {{ $pair->length_cm }} cm · {{ $pair->is_active ? 'V nabídce' : 'Vyřazeno' }}</p>
            <a href="{{ route('admin.skis.edit', $pair) }}">Upravit</a>
            <form method="post" action="{{ route('admin.skis.availability', $pair) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="is_active" value="{{ $pair->is_active ? '0' : '1' }}">
                <button type="submit">{{ $pair->is_active ? 'Vyřadit z nabídky' : 'Vrátit do nabídky' }}</button>
            </form>
        </article>
    @empty
        <p>Zatím tu nejsou žádné lyže.</p>
    @endforelse
@endsection
