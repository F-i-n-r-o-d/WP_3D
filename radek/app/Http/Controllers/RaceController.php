<?php

namespace App\Http\Controllers;

use App\Models\TrainingRun;
use App\Services\TrainingService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RaceController extends Controller
{
    public function __invoke(TrainingRun $run, TrainingService $training): View
    {
        Gate::authorize('view', $run);

        return view('runs.race', [
            'run' => $run,
            'data' => [
                'track' => $run->track->forCanvas(),
                'opponent' => $training->opponent($run),
                'physics' => Arr::only(config('neuro'), [
                    'acceleration', 'max_speed', 'max_turn', 'surfaces', 'max_steps', 'path_every',
                ]),
            ],
        ]);
    }
}
