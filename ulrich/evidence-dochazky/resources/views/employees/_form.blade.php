{{-- Fields shared by the create and edit pages. --}}
<div>
    <x-input-label for="first_name" value="Jméno" />
    <x-text-input id="first_name" name="first_name" type="text" class="mt-1 block w-full" :value="old('first_name', $employee->first_name)" required autofocus />
    <x-input-error class="mt-2" :messages="$errors->get('first_name')" />
</div>

<div>
    <x-input-label for="last_name" value="Příjmení" />
    <x-text-input id="last_name" name="last_name" type="text" class="mt-1 block w-full" :value="old('last_name', $employee->last_name)" required />
    <x-input-error class="mt-2" :messages="$errors->get('last_name')" />
</div>

<div>
    <x-input-label for="pin" value="PIN (4 číslice)" />
    <x-text-input id="pin" name="pin" type="text" inputmode="numeric" maxlength="4" autocomplete="off" class="mt-1 block w-full" :value="old('pin', $employee->pin)" required />
    <x-input-error class="mt-2" :messages="$errors->get('pin')" />
</div>

<div>
    {{-- An unchecked checkbox sends nothing, so the hidden field sends 0 instead. --}}
    <input type="hidden" name="active" value="0">
    <label for="active" class="inline-flex items-center">
        <input id="active" name="active" type="checkbox" value="1" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" @checked(old('active', $employee->active))>
        <span class="ms-2 text-sm text-gray-600">Aktivní</span>
    </label>
    <x-input-error class="mt-2" :messages="$errors->get('active')" />
</div>

<div class="flex items-center gap-4">
    <x-primary-button>{{ __('Save') }}</x-primary-button>
    <a href="{{ route('employees.index') }}" class="text-sm text-gray-600 underline hover:text-gray-900">{{ __('Cancel') }}</a>
</div>
