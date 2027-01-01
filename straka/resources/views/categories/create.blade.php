@extends('layouts.app')

@section('content')
    <h1>Přidat kategorii</h1>

    <form method="POST" action="{{ route('categories.store') }}" class="col-md-6 col-lg-5">
        @csrf

        <div class="mb-3">
            <label for="name" class="form-label">Název</label>
            <input type="text" name="name" id="name" maxlength="50" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" required autofocus>
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="parent_id" class="form-label">Patří pod kategorii</label>
            <select name="parent_id" id="parent_id" class="form-select @error('parent_id') is-invalid @enderror">
                <option value="">-- nic (hlavní kategorie) --</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('parent_id', request('parent')) == $category->id)>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
            <div class="form-text">Když vybereš kategorii, vytvoří se jako její podkategorie.</div>
            @error('parent_id')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary">Uložit</button>
        <a href="{{ route('categories.index') }}" class="btn btn-secondary">Zpět</a>
    </form>
@endsection
