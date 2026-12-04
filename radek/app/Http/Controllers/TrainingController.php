<?php

namespace App\Http\Controllers;

use App\Http\Requests\TrainRequest;
use App\Models\TrainingRun;
use App\Services\TrainingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * JSON endpoints for the run page: train more generations and replay one of them.
 */
class TrainingController extends Controller
{
    public function __construct(private TrainingService $training)
    {
    }

    public function train(TrainRequest $request, TrainingRun $run): JsonResponse
    {
        $generations = $this->training->train($run, $request->integer('count'));

        return response()->json([
            'generations' => array_map(fn ($generation) => [
                'number' => $generation->number,
                'best_fitness' => $generation->best_fitness,
                'avg_fitness' => $generation->avg_fitness,
                'finished_count' => $generation->finished_count,
                'best_time' => $generation->best_time,
            ], $generations),
        ]);
    }

    public function replay(TrainingRun $run, int $number): JsonResponse
    {
        Gate::authorize('view', $run);

        $generation = $run->generations()->where('number', $number)->firstOrFail();
        $cars = $this->training->replay($run, $generation);
        $fitness = array_column($cars, 'fitness');

        return response()->json([
            'generation' => $generation->number,
            'best' => array_search(max($fitness), $fitness, true),
            'cars' => array_map(fn ($car) => [
                'fitness' => $car['fitness'],
                'finished' => $car['finished'],
                'steps' => $car['steps'],
                'path' => $car['path'],
            ], $cars),
        ]);
    }
}
