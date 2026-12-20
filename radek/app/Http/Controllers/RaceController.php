<?php

namespace App\Http\Controllers;

use App\Models\TrainingRun;
use App\Services\TrainingService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RaceController extends Controller
{
    public function __invoke(Request $request, TrainingRun $run, TrainingService $training): View
    {
        Gate::authorize('view', $run);
        $track = $this->viewedTrack($request, $run);

        return view('runs.race', [
            'run' => $run,
            'track' => $track,
            'data' => [
                'track' => $track->forCanvas(),
                'opponent' => $training->opponent($run, $track),
                'lapsUrl' => route('runs.laps.store', [$run, 'track' => $track->id]),
                'physics' => Arr::only($track->simConfig(), [
                    'acceleration', 'max_speed', 'max_turn', 'surfaces', 'max_steps', 'path_every', 'steps_per_second',
                    'cell_meters', 'hill_cap', 'hill_pull',
                ]),
            ],
        ]);
    }
}
