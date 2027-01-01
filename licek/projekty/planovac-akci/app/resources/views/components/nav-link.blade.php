@props(['active'])

@php
$classes = ($active ?? false)
            ? 'inline-flex min-h-[44px] items-center px-3 text-sm font-semibold text-ink shadow-[inset_0_-4px_0_0_#E4572E]'
            : 'inline-flex min-h-[44px] items-center px-3 text-sm font-semibold text-muted hover:text-ink';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if ($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
