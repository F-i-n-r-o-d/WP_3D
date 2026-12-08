<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center rounded-full bg-ink px-6 py-3 text-sm font-bold text-white hover:bg-ink/85 focus:outline-none focus:ring-2 focus:ring-ink focus:ring-offset-2 transition']) }}>
    {{ $slot }}
</button>
