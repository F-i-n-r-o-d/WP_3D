<x-guest-layout>
    <div class="text-center">
        <p class="font-pixel text-9xl leading-none text-brand">403</p>
        <h1 class="mt-2 text-5xl">Sem nemůžeš</h1>
        <p class="mb-6 mt-3 text-sm text-muted">Na tuhle stránku nemáš oprávnění.</p>
        <a href="{{ route('events.index') }}" class="px-btn px-btn-red">Na přehled akcí</a>
    </div>
</x-guest-layout>
