<?php

/*
 * Pretrains the three mystery brains a campaign can start from and writes them to
 * brains.json beside this script. The file holds only the weights: which tracks a brain
 * learned on stays in RECIPES here, so a player cannot read it out of the app.
 *
 * Run after `php artisan migrate --seed` (the tracks come from the database):
 *     php -d opcache.enable_cli=1 -d opcache.jit=tracing database/data/campaign/make-brains.php
 * The same seeds give the same file, byte for byte. It ends with a table of how each brain
 * drives every track; that table is only printed, never saved.
 */

use App\Models\Track;
use App\Neuro\Evolution;
use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use Illuminate\Contracts\Console\Kernel;
use Random\Engine\Mt19937;
use Random\Randomizer;

require __DIR__.'/../../../vendor/autoload.php';
(require __DIR__.'/../../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

const HIDDEN = 8;
const POPULATION = 100;
const MUTATION_RATE = 0.2;
const MUTATION_STRENGTH = 0.5;

// Each brain: a seed and the tracks it trains on in order, as [how to find the track, generations].
const RECIPES = [
    'brain_1' => ['seed' => 1101, 'stages' => [[['circuit' => 'zandvoort'], 40], [['circuit' => 'monaco'], 80]]],
    'brain_2' => ['seed' => 3303, 'stages' => [[['circuit' => 'red-bull-ring'], 120]]],
    'brain_3' => ['seed' => 2202, 'stages' => [[['circuit' => 'zandvoort'], 40], [['circuit' => 'monza-gp'], 40], [['circuit' => 'spa'], 40]]],
];

$simulation = static fn (Track $track): Simulation => new Simulation(
    $track->grid(), $track->start_x, $track->start_y, $track->start_angle, HIDDEN, $track->simConfig(),
);
$length = NeuralNetwork::genomeLength(config('neuro.inputs'), HIDDEN, config('neuro.outputs'));
$evolution = static fn (int $seed): Evolution => new Evolution(
    new Randomizer(new Mt19937($seed)), MUTATION_RATE, MUTATION_STRENGTH, 2, 3, 'genetic', 'uniform',
);

$brains = [];
foreach (RECIPES as $name => $recipe) {
    $first = $evolution($recipe['seed']);
    $genomes = [];
    for ($car = 0; $car < POPULATION; $car++) {
        $genomes[] = $first->randomGenome($length);
    }

    $number = 0;
    $results = [];
    foreach ($recipe['stages'] as [$where, $generations]) {
        $track = Track::whereNull('user_id')->where($where)->firstOrFail();
        $drive = $simulation($track);

        for ($i = 0; $i < $generations; $i++) {
            $number++;
            if ($number > 1) {
                $genomes = $evolution($recipe['seed'] + $number)->nextGeneration($genomes, array_column($results, 'fitness'));
            }
            $results = $drive->run($genomes);

            if ($number % 20 === 0) {
                printf("%s  generation %3d  %-18s best %6.0f  finished %3d/%d\n", $name, $number, $track->name,
                    max(array_column($results, 'fitness')), count(array_filter(array_column($results, 'finished'))), POPULATION);
            }
        }
    }

    $fitness = array_column($results, 'fitness');
    $best = $genomes[array_search(max($fitness), $fitness, true)];
    // Full precision: a rounded genome drives a different line and can miss a track it learned.
    $brains[$name] = $best;
}

file_put_contents(__DIR__.'/brains.json', json_encode(
    ['hidden' => HIDDEN, 'activation' => 'tanh', 'brains' => $brains],
    JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
)."\n");

echo "\nHow the saved brains drive (finished, share of the lap):\n";
foreach (Track::whereNull('user_id')->orderBy('id')->get() as $track) {
    $row = sprintf('%-18s', $track->name);
    foreach ($brains as $genome) {
        [$result] = $simulation($track)->run([$genome]);
        $row .= sprintf('  %s %.3f', $result['finished'] ? 'yes' : 'no ', $result['progress']);
    }
    echo $row."\n";
}
