<?php

namespace App\Http\Controllers;

use App\Http\Requests\TrainRequest;
use App\Jobs\TrainRunJob;
use App\Models\TrainingRun;
use App\Services\TrainingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * JSON endpoints for the run page: start or stop training, watch its progress, replay a generation.
 */
class TrainingController extends Controller
{
    public function __construct(private TrainingService $training) {}

    /** Raises the target and queues the job. The page then asks progress() for new generations. */
    public function train(TrainRequest $request, TrainingRun $run): JsonResponse
    {
        // Where to train: the track named in the form, or the one the run already stands on.
        $track = $this->viewedTrack($request, $run);
        $target = $this->training->request($run, $request->integer('count'), $track);

        if ($target <= $run->lastGenerationNumber()) {
            return response()->json([
                'message' => "Rozpočet {$run->epochs} epoch je vyčerpaný. Zvýšit ho můžeš dole na stránce.",
            ], 422);
        }

        TrainRunJob::dispatch($run->id);

        return response()->json(['target' => $target, 'track' => $track->id], 202);
    }

    /** Generations newer than ?after=N, and whether the job is still working. */
    public function progress(Request $request, TrainingRun $run): JsonResponse
    {
        Gate::authorize('view', $run);

        $after = max(0, $request->integer('after'));
        $run->refresh();
        $track = $this->viewedTrack($request, $run);

        return response()->json([
            'target' => $run->target_generation,
            'training' => $run->isTraining(),
            'epochsLeft' => $run->epochsLeft(),
            'board' => $this->training->board($run),
            'generations' => $run->generations()
                ->where('number', '>', $after)
                ->get(TrainingRunController::PAGE_COLUMNS)
                ->map(fn ($generation) => $generation->onTrack($track->id)),
        ]);
    }

    public function stop(TrainingRun $run): JsonResponse
    {
        Gate::authorize('update', $run);

        $this->training->stop($run);

        return response()->json(['target' => $run->refresh()->target_generation]);
    }

    public function replay(Request $request, TrainingRun $run, int $number): JsonResponse
    {
        Gate::authorize('view', $run);

        $generation = $run->generations()->where('number', $number)->firstOrFail();
        $replay = $this->training->replay($run, $generation, $this->viewedTrack($request, $run));

        return response()->json([
            'generation' => $generation->number,
            'best' => $replay['best'],
            'cars' => array_map(fn ($car) => [
                'id' => $car['id'],
                'fitness' => $car['fitness'],
                'finished' => $car['finished'],
                'steps' => $car['steps'],
                'path' => $car['path'],
            ], $replay['cars']),
            'brain' => $replay['brain'],
        ]);
    }

    /** Every car of the generation as a thin path: the swarm behind the replayed cars. */
    public function swarm(Request $request, TrainingRun $run, int $number): JsonResponse
    {
        Gate::authorize('view', $run);

        $generation = $run->generations()->where('number', $number)->firstOrFail();

        return response()->json([
            'generation' => $generation->number,
            'cars' => $this->training->swarm($run, $generation, $this->viewedTrack($request, $run)),
        ]);
    }

    /** What the run is chasing: the track record with its path. */
    public function chase(Request $request, TrainingRun $run): JsonResponse
    {
        Gate::authorize('view', $run);

        return response()->json(['record' => $this->training->record($this->viewedTrack($request, $run))]);
    }

    /** How one car was bred: elite copy, or tournaments, inherited genes and mutations. */
    public function lineage(TrainingRun $run, int $number, int $car): JsonResponse
    {
        Gate::authorize('view', $run);

        $generation = $run->generations()->where('number', $number)->firstOrFail();
        abort_unless($car < count($generation->genomes), 404);

        return response()->json($this->training->lineage($run, $generation, $car));
    }

    /** The car's line of ancestors back towards generation 1, newest first. */
    public function ancestry(TrainingRun $run, int $number, int $car): JsonResponse
    {
        Gate::authorize('view', $run);

        $generation = $run->generations()->where('number', $number)->firstOrFail();
        abort_unless($car < count($generation->genomes), 404);

        return response()->json(['line' => $this->training->ancestry($run, $generation, $car)]);
    }
}
