{{-- Public page: employees check in and out with their PIN. --}}
<x-guest-layout>
    <h1 class="text-xl font-semibold text-gray-800 text-center">Docházkový terminál</h1>
    <p class="mt-2 text-sm text-gray-600 text-center">Zadejte svůj PIN a zvolte příchod nebo odchod.</p>

    @if (session('status'))
        <div class="mt-4 p-4 bg-green-100 text-green-800 text-sm text-center rounded-md">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="mt-4 p-4 bg-red-100 text-red-800 text-sm text-center rounded-md">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('terminal.store') }}" class="mt-6">
        @csrf

        <x-input-label for="pin" value="PIN" />
        <x-text-input id="pin" name="pin" type="password" inputmode="numeric" maxlength="4" autocomplete="off" class="mt-1 block w-full text-center text-2xl tracking-widest" required autofocus />

        {{-- Both buttons send the same form, the clicked one decides the action. --}}
        <div class="mt-6 grid grid-cols-2 gap-3">
            <button type="submit" name="action" value="check_in" class="py-3 bg-green-700 text-white rounded-md hover:bg-green-600">Příchod</button>
            <button type="submit" name="action" value="check_out" class="py-3 bg-gray-800 text-white rounded-md hover:bg-gray-700">Odchod</button>
        </div>
    </form>
</x-guest-layout>
