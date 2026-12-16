@extends('admin.layout')

@section('admin')
    @if ($runs->isEmpty())
        <p class="empty">Žádné tréninky.</p>
    @else
        <div class="admin-table-wrap">
            <table class="admin-table" aria-label="Tréninky">
                <thead>
                    <tr><th scope="col">Trénink</th><th scope="col">Generace</th><th scope="col">Akce</th></tr>
                </thead>
                <tbody>
                    @foreach ($runs as $run)
                        <tr>
                            <th scope="row">
                                <a href="{{ route('runs.show', $run) }}">{{ $run->label() }}</a>
                                @if ($run->user)
                                    <span class="hint">{{ $run->user->name }}</span>
                                @endif
                            </th>
                            <td>{{ $run->generations_count }} <span class="admin-unit">generací</span></td>
                            <td>
                                <form method="POST" action="{{ route('admin.runs.delete', $run) }}"
                                    onsubmit="return confirm('Smazat trénink i všechny jeho generace?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="ghost-button danger" type="submit">Smazat</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @include('admin._pages', ['items' => $runs])
@endsection
