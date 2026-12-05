<?php

namespace App\Http\Controllers;

use App\Http\Requests\TrackRequest;
use App\Models\Track;
use App\Services\StarterTrial;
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
            'presets' => Track::whereNotNull('difficulty')
                ->when($user === null, fn ($query) => $query->where('is_public', true))
                ->withCount($myRuns)
                ->orderBy('id')
                ->get(),
            'mine' => $user?->tracks()->withCount($myRuns)->latest()->get() ?? collect(),
            'public' => Track::where('is_public', true)
                ->whereNull('difficulty')
                ->when($user, fn ($query) => $query->where('user_id', '!=', $user->id))
                ->with('user')
                ->withCount($myRuns)
                ->latest()
                ->limit(24) // every tile carries its whole grid, so the page stays small
                ->get(),
        ]);
    }

    public function show(Request $request, Track $track, StarterTrial $trial): View
    {
        Gate::authorize('view', $track);

        $leaderboard = $track->isPreset()
            ? DB::table('training_runs')
                ->join('generations', 'generations.training_run_id', '=', 'training_runs.id')
                ->join('users', 'users.id', '=', 'training_runs.user_id')
                ->where('training_runs.track_id', $track->id)
                ->whereNotNull('generations.best_time')
                ->groupBy('users.id', 'users.name')
                ->select('users.name')
                ->selectRaw('MIN(generations.best_time) as best_time')
                ->orderBy('best_time')
                ->orderBy('users.id')
                ->get()
            : collect();

        return view('tracks.show', [
            'leaderboard' => $leaderboard,
            'trial' => $request->boolean('trial') ? $trial->onTrack($track) : null,
            'track' => $track,
            // Only my runs here; other people's runs are private.
            'runs' => $request->user()?->trainingRuns()
                ->where('track_id', $track->id)
                ->with('latestGeneration')
                ->latest('id')
                ->get() ?? collect(),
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
