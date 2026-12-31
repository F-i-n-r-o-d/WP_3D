<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWorkoutPlanRequest;
use App\Http\Requests\UpdateWorkoutPlanRequest;
use App\Models\WorkoutPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WorkoutPlanController extends Controller
{
    public function index(Request $request)
    {
        $plans = $request->user()
            ->workoutPlans()
            ->withCount('logs')
            ->withSum('logs', 'sets')
            ->latest()
            ->get();

        return view('plans.index', compact('plans'));
    }

    public function store(StoreWorkoutPlanRequest $request)
    {
        $request->user()->workoutPlans()->create($request->validated());

        return redirect()
            ->route('plans.index')
            ->with('status', 'Tréninkový plán byl vytvořen.');
    }

    public function show(Request $request, WorkoutPlan $plan)
    {
        Gate::authorize('view', $plan);

        $exerciseFilter = trim((string) $request->query('exercise', ''));
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $query = $plan->logs()->getQuery();

        if ($exerciseFilter !== '') {
            $query->where('exercise_name', 'like', '%' . $exerciseFilter . '%');
        }

        if ($dateFrom) {
            $query->whereDate('performed_at', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->whereDate('performed_at', '<=', $dateTo);
        }

        $logs = $query->orderByDesc('performed_at')->orderByDesc('id')->get();
        $totalSets = $logs->sum('sets');
        $totalVolume = $logs->sum(fn ($log) => $log->volume());
        $exerciseSuggestions = $plan->logs()->pluck('exercise_name')->unique()->values();

        return view('plans.show', compact(
            'plan',
            'logs',
            'totalSets',
            'totalVolume',
            'exerciseFilter',
            'dateFrom',
            'dateTo',
            'exerciseSuggestions'
        ));
    }

    public function update(UpdateWorkoutPlanRequest $request, WorkoutPlan $plan)
    {
        Gate::authorize('update', $plan);

        $plan->update($request->validated());

        return redirect()
            ->route('plans.show', $plan)
            ->with('status', 'Plán byl úspěšně upraven.');
    }

    public function destroy(WorkoutPlan $plan)
    {
        Gate::authorize('delete', $plan);

        $plan->delete();

        return redirect()
            ->route('plans.index')
            ->with('status', 'Plán a jeho záznamy byly smazány.');
    }
}
