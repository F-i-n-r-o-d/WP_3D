<button {{ $attributes->merge(['type' => 'submit', 'class' => 'px-btn']) }}>
    {{ $slot }}
</button>
