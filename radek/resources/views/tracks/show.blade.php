@extends('layouts.app')

@section('title', $track->name)

@section('content')
    <p class="back"><a href="{{ route('tracks.index') }}">Tratě</a></p>

    <div class="page-head">
        <div>
            <h1>{{ $track->name }}</h1>
            <p class="page-sub">
                @if ($track->isPreset())
                    Předpřipravená trať, obtížnost {{ mb_strtolower($track->difficultyLabel()) }}
                @elseif ($track->user)
                    Trať {{ $track->user_id === auth()->id() ? 'je tvoje' : 'od '.$track->user->name }}
                @endif
            </p>
        </div>
        <div class="head-actions">
            @can('update', $track)
                <a class="ghost-button" href="{{ route('tracks.edit', $track) }}">Upravit</a>
            @endcan
            @can('delete', $track)
                <form method="POST" action="{{ route('tracks.destroy', $track) }}"
                      onsubmit="return confirm('Smazat trať i se všemi tréninky na ní?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="ghost-button danger">Smazat</button>
                </form>
            @endcan
            @auth
                <a class="button" href="{{ route('runs.create', ['track' => $track->id]) }}">Nový trénink</a>
            @else
                <a class="button" href="{{ route('login') }}">Přihlásit se a trénovat</a>
            @endauth
        </div>
    </div>

    <div class="track-panel track-panel-static">
        <canvas data-track="{{ json_encode($track->forCanvas()) }}" aria-label="Trať {{ $track->name }}"></canvas>
    </div>

    <section class="track-section" id="startovni-modely">
        <h2>Startovní modely</h2>
        @if ($trial === null)
            <a href="{{ route('tracks.show', ['track' => $track, 'trial' => 1]) }}#startovni-modely">Vyzkoušet modely na této trati</a>
        @elseif ($trial === [])
            <p class="empty">Žádný startovní model zatím není k dispozici.</p>
        @else
            <p>Každý model jel jednou se svými původními vahami. Výsledky se do žebříčku neukládají.</p>
            <table class="track-leaderboard" aria-label="Výsledky startovních modelů">
                <thead><tr><th scope="col">Model</th><th scope="col">Skóre</th><th scope="col">Cíl</th></tr></thead>
                <tbody>
                    @foreach ($trial as $entry)
                        <tr>
                            <th scope="row">{{ $entry['name'] }}</th>
                            <td>{{ $entry['fitness'] }}</td>
                            <td>{{ $entry['finished'] ? $entry['steps'].' kroků' : 'Nedojel' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @auth
                <p><a href="{{ route('runs.create', ['track' => $track->id, 'starter' => $trial[0]['id']]) }}">Trénovat s modelem {{ $trial[0]['name'] }}</a></p>
            @endauth
        @endif
    </section>

    @auth
        <section class="track-section">
            <h2>Moje tréninky na této trati</h2>
            @if ($runs->isEmpty())
                <p class="empty">Na této trati zatím nemáš žádný trénink.</p>
            @else
                <ol class="run-list">
                    @foreach ($runs as $run)
                        @php($last = $run->latestGeneration)
                        <li>
                            <a href="{{ route('runs.show', $run) }}">
                                <span class="run-list-name">Trénink #{{ $run->id }}</span>
                                <span class="run-list-stat"><b>{{ $last?->number ?? 0 }}</b> generací</span>
                                <span class="run-list-stat"><b>{{ $last ? $last->finished_count.' / '.$run->population_size : '–' }}</b> v cíli</span>
                                <span class="run-list-stat run-list-best"><b>{{ $last?->best_time ?? '–' }}</b> nejlepší čas</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endauth

    @if ($track->isPreset())
        <section class="track-section" aria-labelledby="leaderboard-heading">
            <h2 id="leaderboard-heading">Žebříček trati</h2>
            @if ($leaderboard->isEmpty())
                <p class="empty">Na této trati zatím nikdo nedojel do cíle.</p>
            @else
                <table class="track-leaderboard" aria-labelledby="leaderboard-heading">
                    <thead>
                        <tr><th scope="col">Pořadí</th><th scope="col">Jezdec</th><th scope="col">Čas (kroky)</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($leaderboard as $driver)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <th scope="row">{{ $driver->name }}</th>
                                <td>{{ $driver->best_time }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endif

    <script type="module">
        import { drawPreviews } from '{{ asset('js/track.js') }}';
        drawPreviews();
    </script>
@endsection
