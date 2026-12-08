<x-app-layout>
    <x-slot name="header"><h2 class="text-3xl font-extrabold tracking-tight">Správa uživatelů</h2></x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            @include('partials.flash')
            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-gray-600">
                        <tr><th class="p-3">Jméno</th><th class="p-3">E-mail</th><th class="p-3">Akce / přihlášky</th><th class="p-3">Role a blokace</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr class="border-t">
                                <td class="p-3 font-medium">{{ $user->name }}</td>
                                <td class="p-3">{{ $user->email }}</td>
                                <td class="p-3">{{ $user->events_count }} / {{ $user->registrations_count }}</td>
                                <td class="p-3">
                                    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="flex flex-wrap items-center gap-2">
                                        @csrf @method('PATCH')
                                        <select name="role" class="rounded-md border-gray-300 py-1 text-sm">
                                            <option value="user" @selected($user->role === 'user')>uživatel</option>
                                            <option value="admin" @selected($user->role === 'admin')>admin</option>
                                        </select>
                                        <label class="flex items-center gap-1"><input type="checkbox" name="is_blocked" value="1" @checked($user->is_blocked)> blokovat</label>
                                        <button class="rounded bg-gray-800 px-2 py-1 text-xs text-white">Uložit</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $users->links() }}</div>
        </div>
    </div>
</x-app-layout>
