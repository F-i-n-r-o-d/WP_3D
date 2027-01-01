<form class="card form-card" method="POST"
      action="{{ $vehicle->exists ? route('vehicles.update', $vehicle) : route('vehicles.store') }}">
    @csrf
    @if ($vehicle->exists) @method('PUT') @endif

    <div class="form-row">
        <label for="customer_id">Zákazník</label>
        <select id="customer_id" name="customer_id" required>
            <option value="">Vyber zákazníka</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->id }}"
                    @selected(old('customer_id', $vehicle->customer_id) == $customer->id)>
                    {{ $customer->name }}
                </option>
            @endforeach
        </select>
        @error('customer_id') <div class="form-error">{{ $message }}</div> @enderror
    </div>

    <div class="form-row">
        <label for="spz">SPZ</label>
        <input id="spz" name="spz" value="{{ old('spz', $vehicle->spz) }}" required>
        @error('spz') <div class="form-error">{{ $message }}</div> @enderror
    </div>

    <div class="form-row">
        <label for="car_model">Značka, model a motorizace</label>
        <input id="car_model" name="car_model"
               value="{{ old('car_model', $vehicle->car_model) }}" required>
        @error('car_model') <div class="form-error">{{ $message }}</div> @enderror
    </div>

    <button type="submit">Uložit vozidlo</button>
</form>