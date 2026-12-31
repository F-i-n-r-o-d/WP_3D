<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Tréninkové plány
        </h2>
    </x-slot>

    <div class="py-8 max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
        @if (session('status'))
            <div class="p-4 bg-green-100 text-green-800 rounded-md text-sm">
                {{ session('status') }}
            </div>
        @endif

        <div class="bg-white p-6 shadow sm:rounded-lg">
            <h3 class="text-base font-medium text-gray-800 mb-3">Nový tréninkový plán</h3>
            <form method="POST" action="{{ route('plans.store') }}" class="space-y-3">
                @csrf
                <div class="flex flex-col sm:flex-row gap-3">
                    <input type="text" name="name" value="{{ old('name') }}"
                           placeholder="Název plánu (např. Den nohou, Horní část těla)"
                           class="flex-1 border-gray-300 rounded-md shadow-sm" required>
                    <button type="submit"
                            class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 shrink-0">
                        Vytvořit plán
                    </button>
                </div>
                <input type="text" name="notes" value="{{ old('notes') }}"
                       placeholder="Volitelná poznámka k plánu (např. zaměření na sílu, 3× týdně)"
                       class="w-full border-gray-300 rounded-md shadow-sm text-sm">
                @error('name')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
                @error('notes')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </form>
        </div>

        <div class="bg-white shadow sm:rounded-lg divide-y divide-gray-200">
            @forelse ($plans as $plan)
                <div class="p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <a href="{{ route('plans.show', $plan) }}"
                           class="text-lg font-semibold text-indigo-600 hover:underline">
                            {{ $plan->name }}
                        </a>
                        @if ($plan->notes)
                            <p class="text-sm text-gray-600 mt-0.5">{{ $plan->notes }}</p>
                        @endif
                        <p class="text-xs text-gray-500 mt-1">
                            Záznamů: {{ $plan->logs_count }} &bull; Celkem sérií: {{ $plan->logs_sum_sets ?? 0 }}
                        </p>
                    </div>
                    <div class="flex items-center gap-4">
                        <a href="{{ route('plans.show', $plan) }}"
                           class="text-sm text-gray-700 hover:text-indigo-600 font-medium">
                            Otevřít
                        </a>
                        <form method="POST" action="{{ route('plans.destroy', $plan) }}"
                              onsubmit="return confirm('Opravdu smazat plán včetně všech záznamů?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-sm text-red-600 hover:underline">
                                Smazat
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="p-6 text-gray-500 text-sm">
                    Zatím nemáš vytvořený žádný tréninkový plán. Přidej první výše.
                </p>
            @endforelse
        </div>
    </div>
</x-app-layout>
