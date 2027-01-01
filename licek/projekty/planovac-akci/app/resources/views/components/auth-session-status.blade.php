@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'px-line bg-mint px-4 py-3 text-sm font-semibold text-ink']) }}>
        {{ $status }}
    </div>
@endif
