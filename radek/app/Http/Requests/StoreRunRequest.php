<?php

namespace App\Http\Requests;

use App\Models\Track;
use App\Neuro\Evolution;
use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRunRequest extends FormRequest
{
    public function rules(): array
    {
        $user = $this->user();

        // The track must exist and be usable by this user (TrackPolicy::view): public or own,
        // any track for an admin. A missing track and someone else's private track give the
        // same error, so nobody can probe which private tracks exist.
        $usableTrack = Rule::exists('tracks', 'id');
        if (! $user->is_admin) {
            $usableTrack->where(fn (Builder $query) => $query->where('is_public', true)->orWhere('user_id', $user->id));
        }

        // Transfer (F16) from my own run, or a pretrained starter (F17, a run with no owner).
        // The source must have at least one generation to take the best car from.
        $usableSource = Rule::exists('training_runs', 'id')->where(fn (Builder $query) => $query
            ->where(fn (Builder $q) => $q->where('user_id', $user->id)->orWhereNull('user_id'))
            ->whereExists(fn (Builder $q) => $q->from('generations')->whereColumn('generations.training_run_id', 'training_runs.id')));

        // An exam track is the frozen final test, so no run may be created on it.
        $examTrack = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_numeric($value) && Track::query()->whereKey((int) $value)->where('is_exam', true)->exists()) {
                $fail('Na této trati se netrénuje, je to zkouška.');
            }
        };

        // Ranges from F12. The lab settings below them are optional: a field that is not sent
        // keeps the default of the model (TrainingRun::$attributes).
        return [
            'track_id' => ['required', 'integer', $usableTrack, $examTrack],
            'name' => ['nullable', 'string', 'max:60'],
            'epochs' => ['integer', 'min:10', 'max:1000'],
            'activation' => [Rule::in(NeuralNetwork::ACTIVATIONS)],
            'optimizer' => [Rule::in(Evolution::OPTIMIZERS)],
            'crossover' => [Rule::in(Evolution::CROSSOVERS)],
            'scoring' => [Rule::in(Simulation::SCORINGS)],
            // Elites are copied unchanged, so there must be fewer of them than cars.
            'elite_count' => ['integer', 'min:0', 'max:10', 'lt:population_size'],
            'tournament_size' => ['integer', 'min:2', 'max:10'],
            'mutation_decay' => ['numeric', 'min:0.9', 'max:1'],
            'population_size' => ['required', 'integer', 'min:10', 'max:1000'],
            'hidden_size' => ['required', 'integer', 'min:4', 'max:10'],
            'mutation_rate' => ['required', 'numeric', 'min:0.01', 'max:0.5'],
            'mutation_strength' => ['required', 'numeric', 'min:0.05', 'max:2'],
            'seed' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'parent_run_id' => ['nullable', 'integer', $usableSource],
        ];
    }
}
