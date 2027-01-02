@if ($errors->any())
    <ul role="alert">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif

<p>
    <label for="name">Název</label>
    <input id="name" name="name" value="{{ old('name', $ski->name) }}" maxlength="255" required>
</p>
<p>
    <label for="type">Typ</label>
    <input id="type" name="type" value="{{ old('type', $ski->type) }}" maxlength="255" required>
</p>
<p>
    <label for="length_cm">Délka v cm</label>
    <input id="length_cm" name="length_cm" type="number" min="1" max="65535"
        value="{{ old('length_cm', $ski->length_cm) }}" required>
</p>
