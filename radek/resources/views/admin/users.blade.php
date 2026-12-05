@extends('admin.layout')

@section('admin')
    <div class="admin-table-wrap">
        <table class="admin-table" aria-label="Účty">
            <thead>
                <tr><th scope="col">Účet</th><th class="admin-role" scope="col">Role</th><th scope="col">Akce</th></tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <th scope="row">
                            {{ $user->name }}
                            <span class="hint">{{ $user->email }}</span>
                            <span class="hint admin-role-small">{{ $user->is_admin ? 'Administrátor' : 'Uživatel' }}</span>
                        </th>
                        <td class="admin-role">{{ $user->is_admin ? 'Administrátor' : 'Uživatel' }}</td>
                        <td>
                            @if ($user->id === auth()->id())
                                <span class="hint">Tvůj účet</span>
                            @else
                                <div class="head-actions">
                                    <form method="POST" action="{{ route('admin.users.role', $user) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="is_admin" value="{{ $user->is_admin ? 0 : 1 }}">
                                        <button class="ghost-button" type="submit">{{ $user->is_admin ? 'Odebrat roli' : 'Udělit roli' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.users.delete', $user) }}"
                                        onsubmit="return confirm('Smazat účet, jeho tratě i tréninky všech uživatelů na těchto tratích?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="ghost-button danger" type="submit">Smazat</button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @include('admin._pages', ['items' => $users])
@endsection
