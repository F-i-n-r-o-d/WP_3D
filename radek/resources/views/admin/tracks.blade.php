@extends('admin.layout')

@section('admin')
    @if ($tracks->isEmpty())
        <p class="empty">Žádné tratě.</p>
    @else
        <div class="admin-table-wrap">
            <table class="admin-table" aria-label="Tratě">
                <thead>
                    <tr><th scope="col">Trať</th><th scope="col">Viditelnost</th><th scope="col">Akce</th></tr>
                </thead>
                <tbody>
                    @foreach ($tracks as $track)
                        <tr>
                            <th scope="row">
                                <a href="{{ route('tracks.show', $track) }}">{{ $track->name }}</a>
                                <span class="hint">{{ $track->isCircuit() ? 'Okruh' : ($track->isPreset() ? 'Předpřipravená' : $track->user?->name) }} · {{ $track->training_runs_count }} tréninků</span>
                            </th>
                            <td>{{ $track->is_public ? 'Veřejná' : 'Soukromá' }}</td>
                            <td>
                                @can('delete', $track)
                                    <form method="POST" action="{{ route('admin.tracks.delete', $track) }}"
                                        onsubmit="return confirm('Smazat trať i všechny její tréninky?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="ghost-button danger" type="submit">Smazat</button>
                                    </form>
                                @else
                                    <span class="hint">Okruh nejde smazat</span>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @include('admin._pages', ['items' => $tracks])
@endsection
