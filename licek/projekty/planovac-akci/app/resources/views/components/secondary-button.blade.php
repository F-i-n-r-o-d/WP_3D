<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex items-center justify-center rounded-full bg-canvas px-6 py-3 text-sm font-semibold text-ink hover:bg-lilac transition']) }}>
    {{ $slot }}
</button>
