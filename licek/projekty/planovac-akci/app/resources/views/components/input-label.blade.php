@props(['value'])

<label {{ $attributes->merge(['class' => 'px-label']) }}>
    {{ $value ?? $slot }}
</label>
