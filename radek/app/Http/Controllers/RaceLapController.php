<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLapRequest;
use App\Models\RaceLap;
use App\Models\TrainingRun;
use App\Neuro\LapCheck;
use Illuminate\Http\JsonResponse;

/**
 * Saves a player's lap from the race page, but only after the server drove it again (F23).
 */
class RaceLapController extends Controller
{
    public function store(StoreLapRequest $request, TrainingRun $run): JsonResponse
    {
        $track = $this->viewedTrack($request, $run);
        $inputs = $request->validated('inputs');
        $steps = LapCheck::steps($track->grid(), $track->start_x, $track->start_y, $track->start_angle, $inputs, $track->simConfig());

        if ($steps === null) {
            return response()->json(['message' => 'Server jízdu z tvých kláves nezopakoval až do cíle, čas se neuložil.'], 422);
        }

        $lap = new RaceLap(['track_id' => $track->id, 'steps' => $steps, 'inputs' => $inputs]);
        $lap->user()->associate($request->user());
        $lap->save();

        // Place = how many drivers have a better personal best, plus one.
        $personalBest = RaceLap::where('track_id', $track->id)->where('user_id', $request->user()->id)->min('steps');
        $faster = RaceLap::where('track_id', $track->id)
            ->groupBy('user_id')
            ->havingRaw('MIN(steps) < ?', [$personalBest])
            ->get('user_id')
            ->count();

        return response()->json([
            'steps' => $steps,
            'personal_best' => $personalBest,
            'place' => $faster + 1,
        ], 201);
    }
}
