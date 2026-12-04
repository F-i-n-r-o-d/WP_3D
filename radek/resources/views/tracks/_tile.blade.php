{{-- One track in a list: preview, name, and who made it. --}}
<li class="track-tile">
    <a href="{{ route('tracks.show', $track) }}">
        <canvas data-track="{{ json_encode($track->forCanvas()) }}" aria-hidden="true"></canvas>
        <span class="track-tile-name">{{ $track->name }}</span>
        <span class="track-tile-meta">
            @if ($track->isPreset())
                Předpřipravená
            @elseif (auth()->guest())
            @elseif ($track->user_id === auth()->id())
                {{ $track->is_public ? 'Veřejná' : 'Jen pro mě' }}
            @else
                Autor: {{ $track->user->name }}
            @endif
            @if (($track->my_runs_count ?? 0) > 0)
                <span class="track-tile-runs">{{ $track->my_runs_count }} {{ $track->my_runs_count === 1 ? 'trénink' : ($track->my_runs_count < 5 ? 'tréninky' : 'tréninků') }}</span>
            @endif
        </span>
    </a>
</li>
