<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Docházka</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <x-flash-message class="mb-4" />

            {{-- Filters are sent with GET, so they stay in the URL. --}}
            <form method="GET" action="{{ route('attendances.index') }}" class="mb-4 p-6 bg-white shadow-sm sm:rounded-lg flex flex-wrap items-end gap-4">
                <div>
                    <x-input-label for="employee_id" value="Zaměstnanec" />
                    <select id="employee_id" name="employee_id" class="mt-1 block border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        <option value="">Všichni</option>
                        @foreach ($employees as $employee)
                            <option value="{{ $employee->id }}" @selected(request('employee_id') == $employee->id)>
                                {{ $employee->last_name }} {{ $employee->first_name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="from" value="Od" />
                    <x-text-input id="from" name="from" type="date" class="mt-1 block" :value="request('from')" />
                    <x-input-error class="mt-2" :messages="$errors->get('from')" />
                </div>
                <div>
                    <x-input-label for="to" value="Do" />
                    <x-text-input id="to" name="to" type="date" class="mt-1 block" :value="request('to')" />
                    <x-input-error class="mt-2" :messages="$errors->get('to')" />
                </div>
                <x-primary-button class="mb-1">Filtrovat</x-primary-button>
                <a href="{{ route('attendances.index') }}" class="mb-2 text-sm text-gray-600 underline hover:text-gray-900">Zrušit filtr</a>
            </form>

            <div class="bg-white overflow-x-auto shadow-sm sm:rounded-lg">
                <table class="w-full text-left text-sm text-gray-900">
                    <thead class="bg-gray-50 text-gray-600">
                        <tr>
                            <th class="px-6 py-3 font-medium">Zaměstnanec</th>
                            <th class="px-6 py-3 font-medium">Příchod</th>
                            <th class="px-6 py-3 font-medium">Odchod</th>
                            <th class="px-6 py-3 font-medium">Odpracováno</th>
                            <th class="px-6 py-3 font-medium text-right">Akce</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($attendances as $attendance)
                            <tr>
                                <td class="px-6 py-4">{{ $attendance->employee->last_name }} {{ $attendance->employee->first_name }}</td>
                                <td class="px-6 py-4">{{ $attendance->check_in->format('j. n. Y H:i') }}</td>
                                @if ($attendance->check_out)
                                    <td class="px-6 py-4">{{ $attendance->check_out->format('j. n. Y H:i') }}</td>
                                    <td class="px-6 py-4">{{ App\Models\Attendance::formatMinutes($attendance->workedMinutes()) }}</td>
                                @else
                                    <td class="px-6 py-4 text-green-700">V práci</td>
                                    <td class="px-6 py-4">–</td>
                                @endif
                                <td class="px-6 py-4">
                                    <div class="flex justify-end gap-4">
                                        <a href="{{ route('attendances.edit', $attendance) }}" class="text-gray-700 underline hover:text-gray-900">Upravit</a>
                                        <form method="POST" action="{{ route('attendances.destroy', $attendance) }}"
                                            onsubmit="return confirm('Opravdu chcete záznam smazat?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 underline hover:text-red-800">Smazat</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-4 text-gray-500">Žádné záznamy.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4 px-4 sm:px-0">{{ $attendances->links() }}</div>
        </div>
    </div>
</x-app-layout>
