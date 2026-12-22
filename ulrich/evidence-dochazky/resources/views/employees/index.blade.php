<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Zaměstnanci</h2>
            <a href="{{ route('employees.create') }}" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md hover:bg-gray-700">
                Přidat zaměstnance
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-4 p-4 bg-green-100 text-green-800 text-sm sm:rounded-lg">{{ session('status') }}</div>
            @endif

            <div class="bg-white overflow-x-auto shadow-sm sm:rounded-lg">
                <table class="w-full text-left text-sm text-gray-900">
                    <thead class="bg-gray-50 text-gray-600">
                        <tr>
                            <th class="px-6 py-3 font-medium">Příjmení a jméno</th>
                            <th class="px-6 py-3 font-medium">PIN</th>
                            <th class="px-6 py-3 font-medium">Stav</th>
                            <th class="px-6 py-3 font-medium text-right">Akce</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($employees as $employee)
                            <tr>
                                <td class="px-6 py-4">{{ $employee->last_name }} {{ $employee->first_name }}</td>
                                <td class="px-6 py-4">{{ $employee->pin }}</td>
                                <td class="px-6 py-4">
                                    @if ($employee->active)
                                        <span class="text-green-700">Aktivní</span>
                                    @else
                                        <span class="text-gray-500">Neaktivní</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex justify-end gap-4">
                                        <a href="{{ route('employees.edit', $employee) }}" class="text-gray-700 underline hover:text-gray-900">Upravit</a>
                                        <form method="POST" action="{{ route('employees.destroy', $employee) }}"
                                            onsubmit="return confirm('Opravdu chcete zaměstnance smazat?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 underline hover:text-red-800">Smazat</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-4 text-gray-500">Zatím nemáte žádné zaměstnance.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
