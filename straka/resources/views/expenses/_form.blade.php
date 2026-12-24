{{-- spolecny formular pro pridani i upravu vydaje --}}
<div class="row">
    <div class="col-md-6 col-lg-4 mb-3">
        <label for="amount" class="form-label">Částka (Kč)</label>
        <input type="number" step="0.01" min="0.01" name="amount" id="amount" class="form-control @error('amount') is-invalid @enderror" value="{{ old('amount', isset($expense) ? $expense->amount : '') }}" required>
        @error('amount')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-6 col-lg-4 mb-3">
        <label for="date" class="form-label">Datum</label>
        <input type="date" name="date" id="date" class="form-control @error('date') is-invalid @enderror" value="{{ old('date', isset($expense) ? $expense->date->format('Y-m-d') : date('Y-m-d')) }}" required>
        @error('date')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row">
    <div class="col-md-6 col-lg-4 mb-3">
        <label for="category_id" class="form-label">Kategorie</label>
        <select name="category_id" id="category_id" class="form-select @error('category_id') is-invalid @enderror" required>
            <option value="">-- vyber kategorii --</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected(old('category_id', isset($expense) ? $expense->category_id : '') == $category->id)>
                    {{ $category->name }}
                </option>
            @endforeach
        </select>
        @error('category_id')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-6 col-lg-4 mb-3">
        <label for="subcategory_id" class="form-label">Podkategorie (nepovinné)</label>
        <select name="subcategory_id" id="subcategory_id" class="form-select @error('subcategory_id') is-invalid @enderror">
            <option value="">-- žádná --</option>
        </select>
        @error('subcategory_id')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="mb-3 col-lg-8">
    <label for="note" class="form-label">Poznámka</label>
    <input type="text" name="note" id="note" maxlength="255" class="form-control @error('note') is-invalid @enderror" value="{{ old('note', isset($expense) ? $expense->note : '') }}">
    @error('note')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<script>
    // do podkategorii dam jen ty, ktere patri k vybrane kategorii
    const subcategories = @json($subcategories);
    const selectedSubcategory = '{{ old('subcategory_id', isset($expense) ? $expense->subcategory_id : '') }}';

    const categorySelect = document.getElementById('category_id');
    const subcategorySelect = document.getElementById('subcategory_id');

    function fillSubcategories() {
        subcategorySelect.innerHTML = '<option value="">-- žádná --</option>';

        subcategories.forEach(function (subcategory) {
            if (subcategory.parent_id == categorySelect.value) {
                const option = document.createElement('option');
                option.value = subcategory.id;
                option.textContent = subcategory.name;
                if (subcategory.id == selectedSubcategory) {
                    option.selected = true;
                }
                subcategorySelect.appendChild(option);
            }
        });
    }

    categorySelect.addEventListener('change', fillSubcategories);
    fillSubcategories();
</script>
