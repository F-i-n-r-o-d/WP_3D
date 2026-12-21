@extends('layouts.app')

@section('title', $track->name)

@push('head')
    @include('partials.three')
@endpush

@section('content')
    <div class="track-page">
        <header class="track-hero">
            <div class="track-view ground-{{ $track->theme() }}" data-track-view>
                <canvas data-track="{{ json_encode($track->forCanvas()) }}" aria-label="Mapa trati {{ $track->name }}"></canvas>
                <div class="track-stage" data-stage hidden></div>
                <div class="plate">
                    <h1>{{ $track->name }}</h1>
                    <p class="kicker">
                        @if ($track->isPreset())
                            Předpřipravená trať · {{ mb_strtolower($track->difficultyLabel()) }}
                        @elseif ($track->user)
                            Trať {{ $track->user_id === auth()->id() ? 'je tvoje' : 'od '.$track->user->name }}
                        @endif
                    </p>
                </div>
                <div class="view-switch" role="group" aria-label="Pohled na trať" data-view-switch hidden>
                    <button type="button" data-view="3d" aria-pressed="true">3D</button>
                    <button type="button" data-view="map" aria-pressed="false">Mapa</button>
                </div>
            </div>

            <aside class="challenge" aria-labelledby="challenge-heading">
                <h2 id="challenge-heading">
                    @if ($record)
                        Poraz rekord <span class="record-time">{{ \App\Support\LapTime::format($record['steps']) }}</span>
                    @else
                        Buď první v cíli
                    @endif
                </h2>
                <p class="challenge-sub">
                    @if ($record)
                        Rekord drží {{ $record['holder'] }}. Medaile se počítají z něj.
                    @else
                        Na této trati zatím žádné auto nedojelo. První průjezd cílem bude rekord.
                    @endif
                </p>

                {{-- The time to beat in one row, the same three numbers as on the run page. --}}
                @php
                    $time = fn (?int $steps) => \App\Support\LapTime::format($steps);
                    $missing = $record && $myBest !== null ? $myBest - $record['steps'] : null;
                    // The first medal I do not have yet, null when I have them all.
                    $next = collect($medals)->first(fn ($medal) => ! in_array($medal['key'], $earned));
                @endphp
                <dl class="clock challenge-clock">
                    <div class="is-record"><dt>Rekord trati</dt><dd>{{ $time($record['steps'] ?? null) }}</dd></div>
                    @auth
                        <div><dt>Můj nejlepší čas</dt><dd>{{ $time($myBest) }}</dd></div>
                        <div class="clock-gap {{ $missing !== null && $missing <= 0 ? 'is-ahead' : '' }}">
                            <dt>{{ $missing !== null && $missing <= 0 ? 'Rekord' : 'Na rekord chybí' }}</dt>
                            <dd>{{ $missing === null ? '–' : ($missing <= 0 ? 'je můj' : $time($missing)) }}</dd>
                        </div>
                    @endauth
                </dl>

                <ol class="medals" aria-label="Medaile">
                    @foreach ($medals as $medal)
                        <li class="medal medal-{{ $medal['key'] }} {{ in_array($medal['key'], $earned) ? 'is-earned' : '' }}">
                            <span class="medal-mark" aria-hidden="true"></span>
                            <span class="medal-name">{{ $medal['name'] }}</span>
                            <span class="sr-only">{{ in_array($medal['key'], $earned) ? 'splněno' : 'zatím ne' }}</span>
                        </li>
                    @endforeach
                </ol>
                <p class="medal-next">
                    @if ($next === null)
                        Máš všechny čtyři medaile.
                    @elseif ($next['key'] === 'bronze')
                        {{ $next['name'] }} je za první auto v cíli.
                    @elseif ($next['limit'] === null)
                        Další medaile se počítají z rekordu trati, a ten ještě nikdo nezajel.
                    @else
                        {{ $next['name'] }}: {{ $next['key'] === 'record' ? $time($next['limit']).' nebo rychleji' : 'čas do '.$time($next['limit']) }}@auth{{ $myBest !== null ? ', chybí '.$time($myBest - $next['limit']) : '' }}@endauth.
                    @endif
                </p>

                @auth
                    <a class="button" href="{{ route('runs.create', ['track' => $track->id]) }}">Nový trénink</a>
                @else
                    <a class="button" href="{{ route('login') }}">Přihlásit se a trénovat</a>
                @endauth
            </aside>
        </header>

        <dl class="counters track-facts">
            @auth
                <div><dt>Moje tréninky</dt><dd>{{ $runs->count() }}</dd></div>
            @endauth
            <div><dt>Velikost</dt><dd class="is-words">{{ $track->width }} × {{ $track->height }} políček</dd></div>
            <div><dt>Povrchy navíc</dt><dd class="is-words">{{ implode(', ', $track->surfaces()) ?: 'jen asfalt' }}</dd></div>
        </dl>

        <div class="track-columns">
            <div>
                @auth
                    <section class="track-section">
                        <h2>Moje tréninky na této trati</h2>
                        @if ($runs->isEmpty())
                            <p class="empty">Na této trati zatím nemáš žádný trénink. <a href="{{ route('runs.create', ['track' => $track->id]) }}">Začni první.</a></p>
                        @else
                            <ol class="run-list">
                                @foreach ($runs as $run)
                                    @include('runs._row', ['showTrack' => false])
                                @endforeach
                            </ol>
                        @endif
                    </section>
                @endauth

                <section class="track-section" id="startovni-modely">
                    <h2>Startovní modely</h2>
                    @if ($trial === null)
                        <p class="empty">
                            Jak by tu dopadla auta natrénovaná na jiných tratích?
                            <a href="{{ route('tracks.show', ['track' => $track, 'trial' => 1]) }}#startovni-modely">Vyzkoušet modely na této trati</a>
                        </p>
                    @elseif ($trial === [])
                        <p class="empty">Žádný startovní model zatím není k dispozici.</p>
                    @else
                        <p class="empty">Každý model jel jednou se svými původními vahami. Výsledky se do žebříčku neukládají.</p>
                        <table class="board" aria-label="Výsledky startovních modelů">
                            <thead><tr><th scope="col">Model</th><th scope="col">Skóre</th><th scope="col">Čas</th></tr></thead>
                            <tbody>
                                @foreach ($trial as $entry)
                                    <tr>
                                        <th scope="row">{{ $entry['name'] }}</th>
                                        <td>{{ $entry['fitness'] }}</td>
                                        <td>{{ $entry['finished'] ? \App\Support\LapTime::format($entry['steps']) : 'nedojel' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @auth
                            <p><a href="{{ route('runs.create', ['track' => $track->id, 'starter' => $trial[0]['id']]) }}">Trénovat s modelem {{ $trial[0]['name'] }}</a></p>
                        @endauth
                    @endif
                </section>
            </div>

            <div>
                @if ($track->isPreset())
                    <section class="track-section" aria-labelledby="leaderboard-heading">
                        <h2 id="leaderboard-heading">Žebříček trati · AI</h2>
                        @if ($leaderboard->isEmpty())
                            <p class="empty">Na této trati zatím nikdo nedojel do cíle.</p>
                        @else
                            <table class="board" aria-labelledby="leaderboard-heading">
                                <thead>
                                    <tr><th scope="col">Pořadí</th><th scope="col">Trenér</th><th scope="col">Čas</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($leaderboard as $driver)
                                        <tr>
                                            <td>{{ $loop->iteration }}</td>
                                            <th scope="row">{{ $driver->name }}</th>
                                            <td>{{ \App\Support\LapTime::format($driver->best_time) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </section>
                @endif

                <section class="track-section" aria-labelledby="drivers-heading">
                    <h2 id="drivers-heading">Řidiči · ověřená kola</h2>
                    @if ($drivers->isEmpty())
                        <p class="empty">Zatím tu nikdo neodjel ověřené kolo. Otevři trénink a dej si závod proti AI.</p>
                    @else
                        <table class="board" aria-labelledby="drivers-heading">
                            <thead>
                                <tr><th scope="col">Pořadí</th><th scope="col">Řidič</th><th scope="col">Čas</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($drivers as $driver)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <th scope="row">{{ $driver->name }}</th>
                                        <td>{{ \App\Support\LapTime::format($driver->steps) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            </div>
        </div>

        @canany(['update', 'delete'], $track)
        <footer class="head-actions track-manage">
            @can('update', $track)
                <a class="ghost-button" href="{{ route('tracks.edit', $track) }}">Upravit trať</a>
            @endcan
            @can('delete', $track)
                <form method="POST" action="{{ route('tracks.destroy', $track) }}"
                      onsubmit="return confirm('Smazat trať i se všemi tréninky na ní?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="ghost-button danger">Smazat trať</button>
                </form>
            @endcan
        </footer>
        @endcanany
    </div>

    <script type="application/json" id="track-data">@json($track->forCanvas())</script>
    <script type="module" src="{{ asset('js/track-page.js') }}"></script>
@endsection
