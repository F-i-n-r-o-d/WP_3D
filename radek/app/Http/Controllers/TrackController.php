<?php

namespace App\Http\Controllers;

use App\Http\Requests\TrackRequest;
use App\Models\Generation;
use App\Models\Track;
use App\Services\StarterTrial;
use App\Services\TrainingService;
use App\Support\Medals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TrackController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $myRuns = $user ? ['trainingRuns as my_runs_count' => fn ($query) => $query->where('user_id', $user->id)] : [];

        return view('tracks.index', [
            'records' => Track::records(),
            'presets' => Track::whereNotNull('difficulty')
                // A preset the admin hid stays hidden for everyone else, the same rule as TrackPolicy::view.
                ->when(! $user?->is_admin, fn ($query) => $query->where('is_public', true))
                ->trainable() // an exam track is never a choice
                ->withCount($myRuns)
                ->easiestFirst()
                ->get(),
            // The real circuits, which the campaign trains on; the exam circuit stays out like every exam track.
            'circuits' => Track::whereNotNull('circuit')
                ->where('is_public', true)
                ->trainable()
                ->withCount($myRuns)
                ->orderBy('id')
                ->get(),
            'mine' => $user?->tracks()->trainable()->withCount($myRuns)->latest()->get() ?? collect(),
            'public' => Track::where('is_public', true)
                ->whereNull('difficulty')
                ->whereNull('circuit') // the campaign circuits get their own page
                ->when($user, fn ($query) => $query->where('user_id', '!=', $user->id))
                ->trainable() // an exam track is never a choice
                ->with('user')
                ->withCount($myRuns)
                ->latest('id')
                ->simplePaginate(24, pageName: 'verejne'), // every tile carries its whole grid, so 24 per page
        ]);
    }

    public function show(Request $request, Track $track, StarterTrial $trial, TrainingService $training): View
    {
        Gate::authorize('view', $track);

        // The challenge of the track: the record every training chases, and how far my best lap is.
        $record = $training->record($track);
        // My runs that stand on this track or have trained here before moving on.
        $myRuns = $request->user()?->trainingRuns()->outsideCampaigns()->where(fn ($query) => $query
            ->where('track_id', $track->id)
            ->orWhereHas('generations', fn ($generations) => $generations->where('track_id', $track->id)));
        $myBest = $myRuns
            ? Generation::whereIn('training_run_id', (clone $myRuns)->select('id'))->where('track_id', $track->id)->min('best_time')
            : null;

        $leaderboard = $track->isPreset()
            ? DB::table('training_runs')
                ->join('generations', 'generations.training_run_id', '=', 'training_runs.id')
                ->join('users', 'users.id', '=', 'training_runs.user_id')
                ->where('generations.track_id', $track->id)
                ->whereNotNull('generations.best_time')
                ->groupBy('users.id', 'users.name')
                ->select('users.name')
                ->selectRaw('MIN(generations.best_time) as best_time')
                ->orderBy('best_time')
                ->orderBy('users.id')
                ->get()
            : collect();

        // Player laps from the race page, each one checked by the server (F23). Best lap per driver.
        $drivers = DB::table('race_laps')
            ->join('users', 'users.id', '=', 'race_laps.user_id')
            ->where('race_laps.track_id', $track->id)
            ->groupBy('users.id', 'users.name')
            ->select('users.name')
            ->selectRaw('MIN(race_laps.steps) as steps')
            ->orderBy('steps')
            ->orderBy('users.id')
            ->limit(10)
            ->get();

        return view('tracks.show', [
            'record' => $record,
            'myBest' => $myBest,
            'medals' => Medals::thresholds($record['steps'] ?? null),
            'earned' => Medals::earned($record['steps'] ?? null, $myBest),
            'drivers' => $drivers,
            'leaderboard' => $leaderboard,
            'trial' => $request->boolean('trial') ? $trial->onTrack($track) : null,
            'track' => $track,
            // Only my runs here; other people's runs are private.
            'runs' => $myRuns?->with('latestGeneration')
                ->withMin(['generations' => fn ($generations) => $generations->where('track_id', $track->id)], 'best_time')
                ->latest('id')->get() ?? collect(),
        ]);
    }

    public function create(): View
    {
        // An empty grid: all grass, start in the left middle, pointing right.
        $track = new Track([
            'name' => '',
            'is_public' => false,
            'width' => TrackRequest::WIDTH,
            'height' => TrackRequest::HEIGHT,
            'cells' => str_repeat('.', TrackRequest::WIDTH * TrackRequest::HEIGHT),
            'start_x' => 20,
            'start_y' => 50,
            'start_angle' => 0.0,
        ]);

        return view('tracks.editor', ['track' => $track]);
    }

    public function store(TrackRequest $request): RedirectResponse
    {
        $track = new Track($request->trackData());
        $track->user()->associate($request->user());
        $track->save();

        return redirect()->route('tracks.show', $track)->with('status', 'Trať je uložená.');
    }

    public function edit(Track $track): View
    {
        Gate::authorize('update', $track);

        return view('tracks.editor', ['track' => $track]);
    }

    public function update(TrackRequest $request, Track $track): RedirectResponse
    {
        Gate::authorize('update', $track);

        $track->update($request->trackData());

        if ($track->wasChanged(['cells', 'width', 'height', 'start_x', 'start_y', 'start_angle'])) {
            $track->recheckLaps();
        }

        return redirect()->route('tracks.show', $track)->with('status', 'Trať je uložená.');
    }

    /** Deleting a track also deletes its runs (foreign key cascade). */
    public function destroy(Track $track): RedirectResponse
    {
        Gate::authorize('delete', $track);

        $track->delete();

        return redirect()->route('tracks.index')->with('status', 'Trať je smazaná.');
    }
}
