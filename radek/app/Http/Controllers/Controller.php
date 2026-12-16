<?php

namespace App\Http\Controllers;

use App\Models\Track;
use App\Models\TrainingRun;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

abstract class Controller
{
    /**
     * The track a run page is looking at: ?track=<id> when it names a track the user may see,
     * otherwise the track the run stands on. A run can train on several tracks, one after another.
     */
    protected function viewedTrack(Request $request, TrainingRun $run): Track
    {
        if (! $request->filled('track')) {
            // The run stands on its track; an exam track is never a track a run may stand on.
            if ($run->track->is_exam) {
                abort(404);
            }

            return $run->track;
        }

        $track = Track::findTrainable($request->integer('track'));
        Gate::authorize('view', $track);

        return $track;
    }
}
