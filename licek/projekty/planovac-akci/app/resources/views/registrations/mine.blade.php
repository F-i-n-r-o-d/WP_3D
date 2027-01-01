<x-app-layout>
    <x-slot name="header"><h2>Moje přihlášky</h2></x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            @include('partials.flash')
            @if ($events->isEmpty())
                <div class="px-frame bg-white p-12 text-center">
                    <p class="font-pixel text-4xl">Nic tu není</p>
                    <p class="mb-6 mt-2 text-sm text-muted">Zatím nejsi přihlášený na žádnou akci.</p>
                    <a class="px-btn px-btn-red" href="{{ route('events.index') }}">Najít akci</a>
                </div>
            @else
                <div class="grid gap-7 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($events as $event) @include('events._card', ['n' => $loop->index]) @endforeach
                </div>
                <div class="mt-8">{{ $events->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
