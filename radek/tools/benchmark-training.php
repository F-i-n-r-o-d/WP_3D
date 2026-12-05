<?php

declare(strict_types=1);

use App\Models\Track;
use App\Models\TrainingRun;
use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use App\Services\TrainingService;
use Database\Seeders\PresetTrackSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Use a separate connection name even when the app has cached its database configuration.
$file = tempnam(sys_get_temp_dir(), 'neuro-benchmark-');
if ($file === false) {
    throw new RuntimeException('Cannot create temporary SQLite database.');
}
register_shutdown_function(static function () use ($file) {
    DB::disconnect('benchmark');
    unlink($file);
});
config([
    'database.default' => 'benchmark',
    'database.connections.benchmark' => [
        'driver' => 'sqlite',
        'database' => $file,
        'foreign_key_constraints' => true,
        'transaction_mode' => 'IMMEDIATE',
    ],
]);
if (Artisan::call('migrate', ['--database' => 'benchmark', '--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
(new PresetTrackSeeder)->run();
printf("PHP %s | 30 cars | 6 hidden neurons | seeds 1-5\n", PHP_VERSION);
$service = app(TrainingService::class);
foreach (Track::all() as $track) {
    $samples = [];
    foreach (range(1, 5) as $seed) {
        $run = TrainingRun::create([
            'track_id' => $track->id, 'population_size' => 30, 'hidden_size' => 6,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.3, 'seed' => $seed,
        ]);
        $service->train($run, 1);
        $start = hrtime(true);
        $service->train($run->fresh(), 1);
        $samples[] = (hrtime(true) - $start) / 1e9;
    }
    sort($samples);
    printf("%-10s generation 2 incl. save: median %.3f s, max %.3f s\n",
        $track->difficulty, $samples[2], max($samples));
}

// Stationary drivers exercise every sensor and neuron for the full step budget.
$config = config('neuro');
$config['stall_steps'] = $config['max_steps'];
$grid = new TrackGrid(160, 100, str_repeat('#', 15999).'F');
$simulation = new Simulation($grid, 80, 50, 0, 6, $config);
$genome = array_fill(0, NeuralNetwork::genomeLength($config['inputs'], 6, $config['outputs']), 0.0);
$start = hrtime(true);
$cars = $simulation->run(array_fill(0, 30, $genome));
$seconds = (hrtime(true) - $start) / 1e9;
$steps = array_sum(array_column($cars, 'steps'));
if ($steps !== 30 * $config['max_steps']) {
    throw new RuntimeException('Stress sample ended before the full step budget.');
}
printf("Full-budget simulation: %d steps, %.3f s (school target 2 s)\n", $steps, $seconds);
