{{-- One training run in a list. $showTrack: also show and name the track (the "Moje tréninky" page). --}}
@php($last = $run->latestGeneration)
<li>
    <a href="{{ route('runs.show', $run) }}">
        @if ($showTrack)
            {{-- The map is drawn from the track data printed once per track in runs/index. --}}
            <span class="run-list-map ground-{{ $run->track->theme() }}">
                <canvas data-track-of="{{ $run->track_id }}" aria-hidden="true"></canvas>
            </span>
        @endif
        <span class="run-list-name">
            {{ $run->name ?? 'Trénink #'.$run->id }}
            @if ($showTrack)
                <small>stojí na trati {{ $run->track->name }}</small>
            @endif
        </span>
        <span class="run-list-stat"><b>{{ $run->population_size }}</b> aut</span>
        <span class="run-list-stat"><b>{{ $last?->number ?? 0 }}</b> z {{ $run->epochs }} epoch</span>
        <span class="run-list-stat"><b>{{ $last ? $last->finished_count : '–' }}</b> v cíli</span>
        @if ($showTrack)
            {{-- Across tracks a best time means nothing, the overall score does. --}}
            <span class="run-list-stat run-list-best"><b>{{ $last?->score !== null ? number_format($last->score, 1, ',', ' ') : '–' }}</b> skóre</span>
        @else
            <span class="run-list-stat run-list-best"><b>{{ \App\Support\LapTime::format($run->generations_min_best_time) }}</b> nejlepší tady</span>
        @endif
    </a>
</li>
