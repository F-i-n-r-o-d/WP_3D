@props(['active'])

@php
$classes = ($active ?? false)
            ? 'inline-flex items-center rounded-full bg-ink px-4 py-2 text-sm font-semibold text-white transition'
            : 'inline-flex items-center rounded-full px-4 py-2 text-sm font-medium text-ink/60 hover:bg-canvas hover:text-ink transition';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
