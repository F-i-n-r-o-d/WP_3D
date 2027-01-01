@extends('layouts.app')

@section('content')
    <h1>Upravit {{ $category->parent_id ? 'podkategorii' : 'kategorii' }}</h1>

    @if ($category->parent)
        <p class="text-muted text-break">Podkategorie kategorie {{ $category->parent->name }}</p>
    @endif

    <form method="POST" action="{{ route('categories.update', $category) }}" class="col-md-6 col-lg-5">
        @csrf
        @method('PUT')

        <div class="mb-3">
            <label for="name" class="form-label">Název</label>
            <input type="text" name="name" id="name" maxlength="50" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $category->name) }}" required autofocus>
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary">Uložit změny</button>
        <a href="{{ route('categories.index') }}" class="btn btn-secondary">Zpět</a>
    </form>
@endsection
