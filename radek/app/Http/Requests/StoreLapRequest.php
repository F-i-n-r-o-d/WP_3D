<?php

namespace App\Http\Requests;

use App\Models\Track;
use App\Models\TrainingRun;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreLapRequest extends FormRequest
{
    /** A lap can be sent from the race page of a run the user may see. */
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('run'));
    }

    public function rules(): array
    {
        // One digit 0–8 per simulation step (LapCheck), at most max_steps of them.
        return [
            'inputs' => ['required', 'string', 'max:'.$this->track()->maxSteps(), 'regex:/^[0-8]+$/'],
        ];
    }

    /** The track the lap is driven on: the ?track= the race page sent, otherwise the run's track. */
    private function track(): Track
    {
        if ($this->filled('track')) {
            $track = Track::findTrainable($this->integer('track'));
            Gate::authorize('view', $track); // before its step limit shows up in a validation error

            return $track;
        }

        $run = $this->route('run');
        $run = $run instanceof TrainingRun ? $run : TrainingRun::findOrFail($run);
        abort_if($run->track->is_exam, 404);

        return $run->track;
    }
}
