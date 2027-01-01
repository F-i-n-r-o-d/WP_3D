@extends('layouts.app')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="mb-0">Kategorie</h1>
        <a href="{{ route('categories.create') }}" class="btn btn-primary">+ Přidat kategorii</a>
    </div>

    @if ($categories->isEmpty())
        <p>Zatím nemáš žádné kategorie.</p>
    @endif

    <div class="row">
        @foreach ($categories as $category)
            <div class="col-md-6 col-lg-4 mb-3">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <strong class="text-break">{{ $category->name }}</strong>
                        <div class="text-nowrap ms-2">
                            <a href="{{ route('categories.edit', $category) }}" class="btn btn-sm btn-outline-primary">Upravit</a>
                            <form method="POST" action="{{ route('categories.destroy', $category) }}" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Opravdu smazat tuto kategorii i s jejími podkategoriemi?')">Smazat</button>
                            </form>
                        </div>
                    </div>

                    <ul class="list-group list-group-flush">
                        @foreach ($category->children as $subcategory)
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <span class="text-break">{{ $subcategory->name }}</span>
                                <div class="text-nowrap ms-2">
                                    <a href="{{ route('categories.edit', $subcategory) }}" class="btn btn-sm btn-link">Upravit</a>
                                    <form method="POST" action="{{ route('categories.destroy', $subcategory) }}" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-link text-danger" onclick="return confirm('Opravdu smazat tuto podkategorii? Výdaje z ní zůstanou v hlavní kategorii.')">Smazat</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                        <li class="list-group-item">
                            <a href="{{ route('categories.create', ['parent' => $category->id]) }}" class="btn btn-sm btn-outline-secondary">+ Přidat podkategorii</a>
                        </li>
                    </ul>
                </div>
            </div>
        @endforeach
    </div>
@endsection
