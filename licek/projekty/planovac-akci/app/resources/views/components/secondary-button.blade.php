<button {{ $attributes->merge(['type' => 'button', 'class' => 'px-btn px-btn-ghost']) }}>
    {{ $slot }}
</button>
