<x-app-layout>
    <x-slot name="header"><h2>Správa uživatelů</h2></x-slot>
    <div class="py-8">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            @include('partials.flash')
            <div class="px-frame overflow-x-auto bg-white">
                <table class="min-w-full text-sm">
                    <thead class="bg-ink text-left text-xs font-semibold uppercase tracking-[0.12em] text-white">
                        <tr><th class="p-4">Jméno</th><th class="p-4">E-mail</th><th class="p-4">Akce / přihlášky</th><th class="p-4">Role a blokace</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr class="border-t-2 border-dotted border-ink/30 {{ $user->is_blocked ? 'bg-peach/40' : '' }}">
                                <td class="p-4 font-semibold">
                                    {{ $user->name }}
                                    @if ($user->role === 'admin') <span class="px-line ml-1 bg-lemon px-1.5 py-0.5 text-xs font-semibold">admin</span> @endif
                                    @if ($user->is_blocked) <span class="px-line ml-1 bg-peach px-1.5 py-0.5 text-xs font-semibold">blokovaný</span> @endif
                                </td>
                                <td class="p-4 text-muted">{{ $user->email }}</td>
                                <td class="font-pixel p-4 text-2xl tabular-nums">{{ $user->events_count }} / {{ $user->registrations_count }}</td>
                                <td class="p-4">
                                    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="flex flex-wrap items-center gap-3">
                                        @csrf @method('PATCH')
                                        <label class="sr-only" for="role-{{ $user->id }}">Role uživatele {{ $user->name }}</label>
                                        <select id="role-{{ $user->id }}" name="role" class="px-input text-sm">
                                            <option value="user" @selected($user->role === 'user')>uživatel</option>
                                            <option value="admin" @selected($user->role === 'admin')>admin</option>
                                        </select>
                                        <label class="flex min-h-[44px] items-center gap-2 font-semibold"><input type="checkbox" class="px-check" name="is_blocked" value="1" @checked($user->is_blocked)> blokovat</label>
                                        <button class="px-btn px-btn-sm">Uložit</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-8">{{ $users->links() }}</div>
        </div>
    </div>
</x-app-layout>
