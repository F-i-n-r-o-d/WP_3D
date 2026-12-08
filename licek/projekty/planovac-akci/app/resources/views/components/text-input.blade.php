@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'rounded-2xl border-0 bg-canvas px-4 py-3 focus:ring-2 focus:ring-ink']) }}>
