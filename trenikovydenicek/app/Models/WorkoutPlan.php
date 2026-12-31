<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkoutPlan extends Model
{
    protected $fillable = ['user_id', 'name', 'notes'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function logs()
    {
        return $this->hasMany(WorkoutLog::class)
            ->orderByDesc('performed_at')
            ->orderByDesc('id');
    }

    public function totalVolume(): float
    {
        return (float) $this->logs->sum(function (WorkoutLog $log) {
            return $log->sets * $log->reps * (float) $log->weight;
        });
    }
}
