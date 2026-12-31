<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ $plan->name }}
            </h2>
            <a href="{{ route('plans.index') }}" class="text-sm text-indigo-600 hover:underline shrink-0">
                &larr; Zpět na plány
            </a>
        </div>
    </x-slot>

    <div class="py-8 max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
        @if (session('status'))
            <div class="p-4 bg-green-100 text-green-800 rounded-md text-sm">
                {{ session('status') }}
            </div>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white p-4 shadow sm:rounded-lg">
                <p class="text-xs text-gray-500 uppercase">Počet záznamů</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">{{ $logs->count() }}</p>
            </div>
            <div class="bg-white p-4 shadow sm:rounded-lg">
                <p class="text-xs text-gray-500 uppercase">Odjeté série</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">{{ $totalSets }}</p>
            </div>
            <div class="bg-white p-4 shadow sm:rounded-lg">
                <p class="text-xs text-gray-500 uppercase">Celkový objem</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($totalVolume, 0, ',', ' ') }} kg</p>
            </div>
        </div>

        <div class="bg-white p-6 shadow sm:rounded-lg">
            <h3 class="font-medium text-gray-800 mb-3">Upravit plán</h3>
            <form method="POST" action="{{ route('plans.update', $plan) }}" class="space-y-3">
                @csrf
                @method('PUT')
                <div class="flex flex-col sm:flex-row gap-3">
                    <input type="text" name="name" value="{{ old('name', $plan->name) }}"
                           class="flex-1 border-gray-300 rounded-md shadow-sm" required>
                    <button type="submit"
                            class="px-4 py-2 bg-gray-800 text-white rounded-md hover:bg-gray-700 shrink-0">
                        Uložit změny
                    </button>
                </div>
                <input type="text" name="notes" value="{{ old('notes', $plan->notes) }}"
                       placeholder="Poznámka k plánu"
                       class="w-full border-gray-300 rounded-md shadow-sm text-sm">
                @error('name')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </form>
        </div>

        <div class="bg-white p-6 shadow sm:rounded-lg">
            <h3 class="font-medium text-gray-800 mb-3">Zapsat odtrénovaný cvik</h3>
            <form method="POST" action="{{ route('logs.store', $plan) }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-6 gap-3">
                    <input type="text" name="exercise_name" list="exercise-suggestions"
                           value="{{ old('exercise_name') }}" placeholder="Název cviku (např. Dřep)"
                           class="sm:col-span-2 border-gray-300 rounded-md shadow-sm" required>
                    <datalist id="exercise-suggestions">
                        @foreach ($exerciseSuggestions as $suggestion)
                            <option value="{{ $suggestion }}">
                        @endforeach
                    </datalist>

                    <input type="number" name="sets" value="{{ old('sets') }}" placeholder="Série" min="1"
                           class="border-gray-300 rounded-md shadow-sm" required>
                    <input type="number" name="reps" value="{{ old('reps') }}" placeholder="Opakování" min="1"
                           class="border-gray-300 rounded-md shadow-sm" required>
                    <input type="number" step="0.25" name="weight" value="{{ old('weight') }}" placeholder="Váha (kg)" min="0"
                           class="border-gray-300 rounded-md shadow-sm" required>
                    <input type="date" name="performed_at" value="{{ old('performed_at', now()->format('Y-m-d')) }}"
                           class="border-gray-300 rounded-md shadow-sm" required>
                </div>

                <div class="flex flex-col sm:flex-row gap-3">
                    <input type="text" name="notes" value="{{ old('notes') }}"
                           placeholder="Poznámka k sérii (např. RPE 8, pauza 3 min)"
                           class="flex-1 border-gray-300 rounded-md shadow-sm text-sm">
                    <button type="submit"
                            class="px-5 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 shrink-0">
                        Přidat záznam
                    </button>
                </div>

                @if ($errors->any())
                    <ul class="text-sm text-red-600 list-disc list-inside space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
            </form>
        </div>

        <div class="bg-white p-4 shadow sm:rounded-lg">
            <form method="GET" action="{{ route('plans.show', $plan) }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Cvik</label>
                    <input type="text" name="exercise" value="{{ $exerciseFilter }}" placeholder="Hledat cvik..."
                           class="w-full border-gray-300 rounded-md shadow-sm text-sm">
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Od data</label>
                    <input type="date" name="date_from" value="{{ $dateFrom }}"
                           class="w-full border-gray-300 rounded-md shadow-sm text-sm">
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Do data</label>
                    <input type="date" name="date_to" value="{{ $dateTo }}"
                           class="w-full border-gray-300 rounded-md shadow-sm text-sm">
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="px-4 py-2 bg-gray-800 text-white rounded-md text-sm hover:bg-gray-700">
                        Filtrovat
                    </button>
                    <a href="{{ route('plans.show', $plan) }}"
                       class="px-3 py-2 border border-gray-300 text-gray-700 rounded-md text-sm hover:bg-gray-50">
                        Reset
                    </a>
                </div>
            </form>
        </div>

        <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-gray-500">Datum</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-500">Cvik</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-500">Série &times; Opak.</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-500">Váha</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-500">Objem</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-500">Poznámka</th>
                        <th class="px-4 py-3 text-right font-medium text-gray-500">Akce</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($logs as $log)
                        <tr>
                            <td class="px-4 py-3 whitespace-nowrap">{{ $log->performed_at->format('d. m. Y') }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $log->exercise_name }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">{{ $log->sets }} &times; {{ $log->reps }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">{{ (float) $log->weight }} kg</td>
                            <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ number_format($log->volume(), 0, ',', ' ') }} kg</td>
                            <td class="px-4 py-3 text-gray-500">{{ $log->notes ?? '—' }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <form method="POST" action="{{ route('logs.destroy', $log) }}"
                                      onsubmit="return confirm('Smazat tento záznam?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:underline">Smazat</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-gray-500">
                                Žádné záznamy neodpovídají zvoleným kritériím.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
