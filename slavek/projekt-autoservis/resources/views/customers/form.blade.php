@if ($customer->exists)
<form method="POST" action="{{ route('customers.update', $customer) }}">
    @method('PUT')
    @else
    <form method="POST" action="{{ route('customers.store') }}">
        @endif
        @csrf

        <p>
            <label for="name">Jméno a příjmení</label><br>
            <input id="name" name="name" value="{{ old('name', $customer->name) }}" required>
            @error('name') <br><span>{{ $message }}</span> @enderror
        </p>

        <p>
            <label for="phone">Telefon</label><br>
            <input id="phone" name="phone" type="tel" value="{{ old('phone', $customer->phone) }}" required>
            @error('phone') <br><span>{{ $message }}</span> @enderror
        </p>

        <p>
            <label for="email">E-mail (nepovinný)</label><br>
            <input id="email" name="email" type="email" value="{{ old('email', $customer->email) }}">
            @error('email') <br><span>{{ $message }}</span> @enderror
        </p>

        <button type="submit">Uložit</button>
    </form>