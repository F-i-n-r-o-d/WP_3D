@php
    $field = 'mt-1 block w-full rounded-2xl border-0 bg-canvas px-4 py-3 focus:ring-2 focus:ring-ink';
    $dt = fn ($name) => old($name, $event->{$name}?->format('Y-m-d\TH:i'));
@endphp
<div class="space-y-5">
    <div>
        <label class="block text-sm font-semibold text-ink/70" for="title">Název</label>
        <input id="title" name="title" value="{{ old('title', $event->title) }}" class="{{ $field }}" required>
        @error('title') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>
    <div>
        <label class="block text-sm font-semibold text-ink/70" for="description">Popis</label>
        <textarea id="description" name="description" rows="4" class="{{ $field }}">{{ old('description', $event->description) }}</textarea>
        @error('description') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>
    <div>
        <label class="block text-sm font-semibold text-ink/70" for="location">Místo</label>
        <input id="location" name="location" value="{{ old('location', $event->location) }}" class="{{ $field }}" required>
        @error('location') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>
    <div class="grid gap-5 sm:grid-cols-3">
        @foreach (['starts_at' => 'Začátek', 'ends_at' => 'Konec (nepovinné)', 'deadline_at' => 'Uzávěrka přihlášek'] as $name => $label)
            <div>
                <label class="block text-sm font-semibold text-ink/70" for="{{ $name }}">{{ $label }}</label>
                <input type="datetime-local" id="{{ $name }}" name="{{ $name }}" value="{{ $dt($name) }}" class="{{ $field }}" @required($name !== 'ends_at')>
                @error($name) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        @endforeach
    </div>
    <div class="grid gap-5 sm:grid-cols-3">
        @foreach (['capacity' => 'Kapacita', 'min_participants' => 'Minimum lidí', 'deposit' => 'Kauce (0–50 SLV)'] as $name => $label)
            <div>
                <label class="block text-sm font-semibold text-ink/70" for="{{ $name }}">{{ $label }}</label>
                <input type="number" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $event->{$name}) }}" min="0" class="{{ $field }}" required>
                @error($name) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        @endforeach
    </div>
    <p class="text-xs text-gray-500">Když se do uzávěrky nepřihlásí minimum lidí, akce se zruší a kauce se vrátí.</p>
</div>
