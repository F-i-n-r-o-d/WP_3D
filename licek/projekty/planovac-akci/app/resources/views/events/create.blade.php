<x-app-layout>
    <x-slot name="header"><h2>Nová akce</h2></x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('events.store') }}" class="px-frame bg-white p-6 sm:p-8">
                @csrf 
                @include('events._form')
                <div class="mt-8 flex flex-wrap items-center gap-4">
                    <button class="px-btn px-btn-red">Vytvořit akci</button>
                    <a href="{{ url()->previous() }}" class="px-link text-sm">Zpět</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
