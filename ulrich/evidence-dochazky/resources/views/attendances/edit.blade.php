<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Upravit záznam: {{ $attendance->employee->first_name }} {{ $attendance->employee->last_name }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-xl mx-auto sm:px-6 lg:px-8">
            <div class="p-6 bg-white shadow-sm sm:rounded-lg">
                <form method="POST" action="{{ route('attendances.update', $attendance) }}" class="space-y-6">
                    @csrf
                    @method('PUT')

                    {{-- The datetime-local input needs the format 2026-01-31T08:00. --}}
                    <div>
                        <x-input-label for="check_in" value="Příchod" />
                        <x-text-input id="check_in" name="check_in" type="datetime-local" class="mt-1 block w-full" :value="old('check_in', $attendance->check_in->format('Y-m-d\TH:i'))" required />
                        <x-input-error class="mt-2" :messages="$errors->get('check_in')" />
                    </div>

                    <div>
                        <x-input-label for="check_out" value="Odchod (prázdné = je v práci)" />
                        <x-text-input id="check_out" name="check_out" type="datetime-local" class="mt-1 block w-full" :value="old('check_out', $attendance->check_out?->format('Y-m-d\TH:i'))" />
                        <x-input-error class="mt-2" :messages="$errors->get('check_out')" />
                    </div>

                    <div class="flex items-center gap-4">
                        <x-primary-button>{{ __('Save') }}</x-primary-button>
                        <a href="{{ route('attendances.index') }}" class="text-sm text-gray-600 underline hover:text-gray-900">{{ __('Cancel') }}</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
