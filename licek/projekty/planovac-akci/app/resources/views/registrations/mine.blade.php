<x-app-layout>
    <x-slot name="header"><h2 class="text-3xl font-extrabold tracking-tight">Moje přihlášky</h2></x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            @include('partials.flash')
            @if ($events->isEmpty())
                <p class="text-gray-600">Zatím nejsi přihlášený na žádnou akci. <a class="text-indigo-600 underline" href="{{ route('events.index') }}">Najít akci</a></p>
            @else
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($events as $event) @include('events._card') @endforeach
                </div>
                <div class="mt-6">{{ $events->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
