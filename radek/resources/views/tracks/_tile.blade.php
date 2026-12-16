{{-- One track in a list: its map as a picture, name, level or author, and the record to beat. --}}
@php($recordSteps = $records[$track->id] ?? null)
<li class="track-tile">
    <a href="{{ route('tracks.show', $track) }}">
        <span class="track-tile-map ground-{{ $track->theme() }}">
            <canvas data-track="{{ json_encode($track->forCanvas()) }}" aria-hidden="true"></canvas>
        </span>
        <span class="track-tile-name">{{ $track->name }}</span>
        <span class="track-tile-meta">
            <span>
                @if ($track->isPreset())
                    <span class="level level-{{ $track->difficulty }}" aria-hidden="true"><i></i><i></i><i></i></span>
                    {{ $track->difficultyLabel() }}
                @elseif ($track->isCircuit())
                    @php($lengthM = $track->circuitInfo()['length_m'] ?? null)
                    {{ $lengthM ? number_format($lengthM / 1000, 1, ',', ' ').' km' : 'Okruh' }}
                @elseif (auth()->check() && $track->user_id === auth()->id())
                    {{ $track->is_public ? 'Veřejná' : 'Jen pro mě' }}
                @elseif ($track->user)
                    {{ $track->user->name }}
                @endif
                @if (($track->my_runs_count ?? 0) > 0)
                    · {{ $track->my_runs_count }} {{ $track->my_runs_count === 1 ? 'trénink' : ($track->my_runs_count < 5 ? 'tréninky' : 'tréninků') }}
                @endif
            </span>
            <span class="track-tile-record {{ $recordSteps === null ? 'is-none' : '' }}">{{ $recordSteps === null ? 'bez rekordu' : 'rekord '.\App\Support\LapTime::format($recordSteps) }}</span>
        </span>
    </a>
</li>
