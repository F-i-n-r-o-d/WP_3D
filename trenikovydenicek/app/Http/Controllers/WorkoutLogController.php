<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWorkoutLogRequest;
use App\Models\WorkoutLog;
use App\Models\WorkoutPlan;
use Illuminate\Support\Facades\Gate;

class WorkoutLogController extends Controller
{
    public function store(StoreWorkoutLogRequest $request, WorkoutPlan $plan)
    {
        Gate::authorize('createLog', $plan);

        $plan->logs()->create($request->validated());

        return redirect()
            ->route('plans.show', $plan)
            ->with('status', 'Záznam tréninku byl přidán.');
    }

    public function destroy(WorkoutLog $log)
    {
        Gate::authorize('delete', $log->workoutPlan);

        $plan = $log->workoutPlan;
        $log->delete();

        return redirect()
            ->route('plans.show', $plan)
            ->with('status', 'Záznam byl odstraněn.');
    }
}
