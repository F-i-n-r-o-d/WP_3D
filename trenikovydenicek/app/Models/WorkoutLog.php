<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkoutLog extends Model
{
    protected $fillable = [
        'workout_plan_id',
        'exercise_name',
        'sets',
        'reps',
        'weight',
        'performed_at',
        'notes',
    ];

    protected $casts = [
        'performed_at' => 'date',
    ];

    public function workoutPlan()
    {
        return $this->belongsTo(WorkoutPlan::class);
    }

    public function volume(): float
    {
        return $this->sets * $this->reps * (float) $this->weight;
    }
}
