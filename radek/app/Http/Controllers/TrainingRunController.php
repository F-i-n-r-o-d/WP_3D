<?php

namespace App\Http\Controllers;

use App\Models\TrainingRun;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TrainingRunController extends Controller
{
    /** The run page: replay, generation slider, chart and the "Trénuj" button (F12–F14, F18–F20). */
    public function show(TrainingRun $run): View
    {
        Gate::authorize('view', $run);

        $run->load('track');
        $track = $run->track;

        // Everything the replay script needs, passed to it as JSON in the page.
        $data = [
            'trainUrl' => route('runs.train', $run),
            // The script appends /generations/{n}/replay to this.
            'runUrl' => route('runs.show', $run),
            'populationSize' => $run->population_size,
            'pathEvery' => config('neuro.path_every'),
            'track' => [
                'width' => $track->width,
                'height' => $track->height,
                'cells' => $track->cells,
            ],
            'generations' => $run->generations()
                ->get(['number', 'best_fitness', 'avg_fitness', 'finished_count', 'best_time'])
                ->toArray(),
        ];

        return view('runs.show', ['run' => $run, 'track' => $track, 'data' => $data]);
    }
}
