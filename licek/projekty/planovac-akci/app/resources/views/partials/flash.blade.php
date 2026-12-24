@if (session('status'))
    <div data-celebrate role="status" class="px-frame px-flash mb-6 flex items-center gap-3 bg-mint px-5 py-3 text-sm font-semibold text-ink">
        <x-px-icon name="check" :size="20" />{{ session('status') }}
    </div>
@endif
@if (session('error'))
    <div role="alert" class="px-frame px-flash mb-6 bg-peach px-5 py-3 text-sm font-semibold text-ink">{{ session('error') }}</div>
@endif
