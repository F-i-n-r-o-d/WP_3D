<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Měsíční přehled {{ $month->format('n/Y') }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <form method="GET" action="{{ route('reports.index') }}" class="mb-4 p-6 bg-white shadow-sm sm:rounded-lg flex flex-wrap items-end gap-4">
                <div>
                    <x-input-label for="month" value="Měsíc (RRRR-MM)" />
                    <x-text-input id="month" name="month" type="month" class="mt-1 block" :value="$month->format('Y-m')" required />
                    <x-input-error class="mt-2" :messages="$errors->get('month')" />
                </div>
                <x-primary-button class="mb-1">Zobrazit</x-primary-button>
            </form>

            <div class="bg-white overflow-x-auto shadow-sm sm:rounded-lg">
                <table class="w-full text-left text-sm text-gray-900">
                    <thead class="bg-gray-50 text-gray-600">
                        <tr>
                            <th class="px-6 py-3 font-medium">Zaměstnanec</th>
                            <th class="px-6 py-3 font-medium">Počet směn</th>
                            <th class="px-6 py-3 font-medium">Odpracováno (h:min)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($rows as $row)
                            <tr>
                                <td class="px-6 py-4">{{ $row['name'] }}</td>
                                <td class="px-6 py-4">{{ $row['shifts'] }}</td>
                                <td class="px-6 py-4">{{ App\Models\Attendance::formatMinutes($row['minutes']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-6 py-4 text-gray-500">Zatím nemáte žádné zaměstnance.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <p class="mt-4 px-4 sm:px-0 text-sm text-gray-600">Počítají se jen dokončené směny. Směna přes půlnoc patří do měsíce, ve kterém začala.</p>
        </div>
    </div>
</x-app-layout>
