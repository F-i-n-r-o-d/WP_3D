@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full px-4 py-3 text-start text-base font-semibold bg-ink text-white'
            : 'block w-full px-4 py-3 text-start text-base font-semibold text-ink hover:bg-canvas';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
