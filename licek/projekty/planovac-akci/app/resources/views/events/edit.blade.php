<x-app-layout>
    <x-slot name="header"><h2 class="text-3xl font-extrabold tracking-tight">Upravit akci</h2></x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('events.update', $event) }}" class="rounded-4xl bg-white p-7">
                @csrf @method('PUT')
                @include('events._form')
                <div class="mt-6 flex items-center gap-3">
                    <button class="rounded-full bg-ink px-6 py-3 text-sm font-bold text-white hover:bg-ink/85">Uložit změny</button>
                    <a href="{{ url()->previous() }}" class="text-sm text-gray-600">Zpět</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
