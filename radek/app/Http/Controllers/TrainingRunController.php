<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRunRequest;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Neuro\TrackGrid;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TrainingRunController extends Controller
{
    /** The form for a new run on one track (F12). */
    public function create(Request $request): View
    {
        $request->validate(['track' => ['required', 'integer']]);
        $track = Track::findOrFail($request->query('track'));
        Gate::authorize('view', $track);

        // Where the first generation can come from: the pretrained starters and my runs that have cars.
        $sources = TrainingRun::with(['track', 'latestGeneration'])
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $request->user()->id))
            ->has('generations')
            ->orderByRaw('user_id is not null') // pretrained starters first
            ->orderByRaw('case when track_id = ? then 0 else 1 end', [$track->id])
            ->latest('id')
            ->get();

        return view('runs.create', [
            'track' => $track,
            'sources' => $sources,
            'starterId' => $sources->first(fn ($source) => $source->isPretrained() && $source->id === $request->integer('starter'))?->id,
            'defaults' => [
                'population_size' => 30,
                'hidden_size' => config('neuro.hidden_default'),
                'mutation_rate' => 0.1,
                'mutation_strength' => 0.5,
            ],
        ]);
    }

    public function store(StoreRunRequest $request): RedirectResponse
    {
        $data = $request->validated();
        // Without a seed, pick one, so the run can still be repeated later (N3).
        $data['seed'] ??= random_int(0, 2_147_483_647);
        // A transferred brain keeps its shape, so the hidden layer comes from the source run.
        if (isset($data['parent_run_id'])) {
            $data['hidden_size'] = TrainingRun::findOrFail($data['parent_run_id'])->hidden_size;
        }

        $run = new TrainingRun($data);
        $run->user()->associate($request->user());
        $run->save();

        return redirect()->route('runs.show', $run);
    }

    /** The run page: replay, generation slider, chart and the "Trénuj" button (F12–F14, F18–F20). */
    public function show(Request $request, TrainingRun $run): View
    {
        Gate::authorize('view', $run);

        $run->load(['track', 'parent.track']);
        $track = $run->track;

        // Only my own other runs on this track can be laid next to this one, whoever owns the run itself.
        $others = $request->user()->trainingRuns()
            ->where('track_id', $run->track_id)
            ->whereKeyNot($run->id);

        $candidateRuns = (clone $others)->has('generations')->latest('id')->get(['id']);

        // ?compare=<id>: a single positive integer naming one of the runs above, otherwise 404.
        $comparison = null;
        if ($request->query->has('compare')) {
            $compareId = filter_var($request->query('compare'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if($compareId === false, 404);
            // Only the numbers for the chart are loaded, never the genomes.
            $comparison = $others->with('generations:training_run_id,number,best_fitness,avg_fitness')
                ->findOrFail($compareId);
        }

        // Everything the replay script needs, passed to it as JSON in the page.
        $data = [
            'trainUrl' => route('runs.train', $run),
            // The script appends /generations/{n}/replay to this.
            'runUrl' => route('runs.show', $run),
            'populationSize' => $run->population_size,
            'pathEvery' => config('neuro.path_every'),
            'track' => $track->forCanvas(),
            // Sensor settings, so the replay can draw the best car's rays.
            'sensors' => [
                'angles' => config('neuro.sensor_angles_deg'),
                'range' => config('neuro.sensor_range'),
                'drivable' => TrackGrid::DRIVABLE,
            ],
            'generations' => $run->generations()
                ->get(['number', 'best_fitness', 'avg_fitness', 'finished_count', 'best_time'])
                ->toArray(),
            'comparison' => $comparison === null ? null : [
                'id' => $comparison->id,
                'generations' => $comparison->generations
                    ->map(fn ($generation) => $generation->only(['number', 'best_fitness', 'avg_fitness']))
                    ->all(),
            ],
        ];

        return view('runs.show', [
            'run' => $run,
            'track' => $track,
            'data' => $data,
            'candidateRuns' => $candidateRuns,
            'comparison' => $comparison,
        ]);
    }
}
