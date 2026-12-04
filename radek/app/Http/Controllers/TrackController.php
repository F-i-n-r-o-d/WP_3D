<?php

namespace App\Http\Controllers;

use App\Models\Track;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TrackController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $myRuns = ['trainingRuns as my_runs_count' => fn ($query) => $query->where('user_id', $user->id)];

        return view('tracks.index', [
            'presets' => Track::whereNotNull('difficulty')->withCount($myRuns)->orderBy('id')->get(),
            'mine' => $user->tracks()->withCount($myRuns)->latest()->get(),
            'public' => Track::where('is_public', true)
                ->whereNull('difficulty')
                ->where('user_id', '!=', $user->id)
                ->with('user')
                ->withCount($myRuns)
                ->latest()
                ->limit(24) // every tile carries its whole grid, so the page stays small
                ->get(),
        ]);
    }

    public function show(Request $request, Track $track): View
    {
        Gate::authorize('view', $track);

        return view('tracks.show', [
            'track' => $track,
            // Only my runs here; other people's runs are private.
            'runs' => $request->user()->trainingRuns()
                ->where('track_id', $track->id)
                ->with('latestGeneration')
                ->latest('id')
                ->get(),
        ]);
    }
}
