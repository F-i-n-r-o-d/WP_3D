@php
    $dt = fn ($name) => old($name, $event->{$name}?->format('Y-m-d\TH:i'));
@endphp
<div class="space-y-6">
    <div>
        <label class="px-label" for="title">Název</label>
        <input id="title" name="title" value="{{ old('title', $event->title) }}" class="px-input block w-full" required>
        @error('title') <p class="px-error">{{ $message }}</p> @enderror
    </div>
    <div>
        <label class="px-label" for="description">Popis</label>
        <textarea id="description" name="description" rows="4" class="px-input block w-full">{{ old('description', $event->description) }}</textarea>
        @error('description') <p class="px-error">{{ $message }}</p> @enderror
    </div>
    <div>
        <label class="px-label" for="location">Místo</label>
        <input id="location" name="location" value="{{ old('location', $event->location) }}" class="px-input block w-full" required>
        @error('location') <p class="px-error">{{ $message }}</p> @enderror
    </div>

    <fieldset class="border-t-4 border-dotted border-ink/40 pt-5">
        <legend class="font-pixel pr-3 text-3xl leading-none">Kdy</legend>
        <div class="grid gap-5 sm:grid-cols-3">
            @foreach (['starts_at' => 'Začátek', 'ends_at' => 'Konec (nepovinné)', 'deadline_at' => 'Uzávěrka přihlášek'] as $name => $label)
                <div>
                    <label class="px-label" for="{{ $name }}">{{ $label }}</label>
                    <input type="datetime-local" id="{{ $name }}" name="{{ $name }}" value="{{ $dt($name) }}" class="px-input block w-full" @required($name !== 'ends_at')>
                    @error($name) <p class="px-error">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
    </fieldset>

    <fieldset class="border-t-4 border-dotted border-ink/40 pt-5">
        <legend class="font-pixel pr-3 text-3xl leading-none">Lidi a kauce</legend>
        <div class="grid gap-5 sm:grid-cols-3">
            @foreach (['capacity' => 'Kapacita', 'min_participants' => 'Minimum lidí', 'deposit' => 'Kauce (0–50 SLV)'] as $name => $label)
                <div>
                    <label class="px-label" for="{{ $name }}">{{ $label }}</label>
                    <input type="number" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $event->{$name}) }}" min="0" class="px-input font-pixel block w-full text-2xl tabular-nums" required>
                    @error($name) <p class="px-error">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
        <p class="mt-4 text-sm text-muted">Když se do uzávěrky nepřihlásí minimum lidí, akce se zruší a kauce se vrátí.</p>
    </fieldset>
</div>
