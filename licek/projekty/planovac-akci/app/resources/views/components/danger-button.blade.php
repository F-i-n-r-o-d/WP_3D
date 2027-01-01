<button {{ $attributes->merge(['type' => 'submit', 'class' => 'px-btn px-btn-red']) }}>
    {{ $slot }}
</button>
