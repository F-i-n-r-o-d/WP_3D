<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <h3 class="px-6 py-4 font-semibold text-gray-800">Právě v práci ({{ $attendances->count() }})</h3>

                <ul class="border-t border-gray-100 divide-y divide-gray-100 text-sm text-gray-900">
                    @forelse ($attendances as $attendance)
                        <li class="px-6 py-4 flex justify-between">
                            <span>{{ $attendance->employee->last_name }} {{ $attendance->employee->first_name }}</span>
                            <span class="text-gray-600">od {{ $attendance->check_in->format('j. n. Y H:i') }}</span>
                        </li>
                    @empty
                        <li class="px-6 py-4 text-gray-500">Nikdo teď není v práci.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
