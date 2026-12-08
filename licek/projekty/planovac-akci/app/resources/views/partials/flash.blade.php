@if (session('status'))
    <div class="mb-5 rounded-3xl bg-mint px-5 py-3 text-sm font-semibold text-ink">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="mb-5 rounded-3xl bg-peach px-5 py-3 text-sm font-semibold text-ink">{{ session('error') }}</div>
@endif
