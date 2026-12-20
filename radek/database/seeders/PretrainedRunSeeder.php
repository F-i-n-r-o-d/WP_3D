<?php

namespace Database\Seeders;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Neuro\NeuralNetwork;
use Illuminate\Database\Seeder;

/**
 * Stores each pretrained car (F17) as a run without an owner, with one generation
 * that holds just that car. Starting "from the pretrained model" is then the same
 * thing as a transfer from this run (F16), so there is only one mechanism.
 */
class PretrainedRunSeeder extends Seeder
{
    public function run(): void
    {
        $circuits = json_decode(
            file_get_contents(database_path('data/tracks/circuits.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        foreach ($circuits as $key => $circuit) {
            $starter = $circuit['starter'] ?? null;
            if ($starter === null) {
                continue;
            }

            $path = database_path('data/'.$starter);
            $model = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

            $inputs = config('neuro.inputs');
            $outputs = config('neuro.outputs');
            $hidden = (int) ($model['hidden'] ?? config('neuro.hidden_default'));
            $genome = $model['genome'] ?? null;

            if (! is_array($genome) || count($genome) !== NeuralNetwork::genomeLength($inputs, $hidden, $outputs)) {
                throw new \RuntimeException("The starter {$starter} does not fit a network with {$inputs} inputs; retrain it.");
            }

            $track = Track::where('circuit', $key)->whereNull('user_id')->firstOrFail();

            $this->seedModel($track, $model, $hidden);
        }
    }

    private function seedModel(Track $track, array $model, int $hidden): void
    {
        $run = TrainingRun::whereNull('user_id')->where('track_id', $track->id)->first()
            ?? new TrainingRun(['track_id' => $track->id]);
        $run->fill([
            'population_size' => 30,
            'hidden_size' => $hidden,
            'mutation_rate' => 0.1,
            'mutation_strength' => 0.3,
            'seed' => $model['seed'],
        ]);
        $run->save();

        // Running the seeder again replaces the car instead of adding another generation.
        $run->generations()->delete();
        $run->generations()->create([
            'number' => $model['generation'],
            'genomes' => [$model['genome']],
            'fitness' => [$model['fitness']],
            'best_fitness' => $model['fitness'],
            'avg_fitness' => $model['fitness'],
            'finished_count' => ! empty($model['finished']) ? 1 : 0,
            'best_time' => ! empty($model['finished']) ? $model['steps'] : null,
        ]);
    }
}
