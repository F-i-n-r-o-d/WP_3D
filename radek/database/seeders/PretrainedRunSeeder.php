<?php

namespace Database\Seeders;

use App\Models\Track;
use App\Models\TrainingRun;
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
        $presets = require database_path('data/tracks/presets.php');
        foreach ($presets as $preset) {
            $model = json_decode(file_get_contents(database_path('data/'.$preset['starter'])), true, flags: JSON_THROW_ON_ERROR);
            $this->seedModel($model);
        }
    }

    private function seedModel(array $model): void
    {
        $track = Track::where('difficulty', $model['track'])->whereNull('user_id')->firstOrFail();

        $run = TrainingRun::whereNull('user_id')->where('track_id', $track->id)->first()
            ?? new TrainingRun(['track_id' => $track->id]);
        $run->fill([
            'population_size' => 30,
            'hidden_size' => $model['hidden'],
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
            'finished_count' => $model['finished'] ? 1 : 0,
            'best_time' => $model['finished'] ? $model['steps'] : null,
        ]);
    }
}
