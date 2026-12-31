<form class="card form-card" method="POST"
    action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}">
    @csrf
    @if ($customer->exists) @method('PUT') @endif

    <div class="form-row">
        <label for="name">Jméno a příjmení</label>
        <input id="name" name="name" value="{{ old('name', $customer->name) }}" required>
        @error('name') <div class="form-error">{{ $message }}</div> @enderror
    </div>

    <div class="form-row">
        <label for="phone">Telefon</label>
        <input id="phone" name="phone" type="tel" value="{{ old('phone', $customer->phone) }}" required>
        @error('phone') <div class="form-error">{{ $message }}</div> @enderror
    </div>

    <div class="form-row">
        <label for="email">E-mail (nepovinný)</label>
        <input id="email" name="email" type="email" value="{{ old('email', $customer->email) }}">
        @error('email') <div class="form-error">{{ $message }}</div> @enderror
    </div>

    <button type="submit">Uložit zákazníka</button>
</form>