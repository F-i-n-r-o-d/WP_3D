<?php

namespace App\Console\Commands;

use App\Neuro\Evolution;
use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use Illuminate\Console\Command;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Trains the starter model on a circuit and saves the best genome (F17).
 * The seeder later puts it into the database, so users can start from it instead of random weights.
 */
class PretrainCommand extends Command
{
    protected $signature = 'neuro:pretrain
        {--track=red-bull-ring : Key of the circuit}
        {--generations=150}
        {--population=30}
        {--hidden=6}
        {--mutation-rate=0.1}
        {--mutation-strength=0.3}
        {--seed=1}
        {--output= : Where to write the saved model (default: the circuit starter file)}';

    protected $description = 'Train the starter model on a circuit and save it under database/data';

    public function handle(): int
    {
        $config = config('neuro');
        $circuits = json_decode(file_get_contents(database_path('data/tracks/circuits.json')), true, flags: JSON_THROW_ON_ERROR);
        $track = (string) $this->option('track');
        if (! isset($circuits[$track])) {
            $this->error('Unknown circuit: '.$track);

            return self::FAILURE;
        }
        $circuit = $circuits[$track];
        $grid = $this->circuitGrid($circuit);

        $hidden = (int) $this->option('hidden');
        $seed = (int) $this->option('seed');
        // A real circuit has its own step limit; the fixed config value no longer applies.
        $config = array_merge($config, isset($circuit['max_steps']) ? ['max_steps' => $circuit['max_steps']] : []);
        $simulation = new Simulation($grid, $circuit['start_x'], $circuit['start_y'], $circuit['start_angle'], $hidden, $config);
        $genomeLength = NeuralNetwork::genomeLength($config['inputs'], $hidden, $config['outputs']);

        $population = $this->firstPopulation($seed, (int) $this->option('population'), $genomeLength);

        $best = null;

        for ($number = 1; $number <= (int) $this->option('generations'); $number++) {
            $results = $simulation->run($population);
            $fitness = array_column($results, 'fitness');

            // Remember the best car seen in any generation, not only the last one.
            $index = array_search(max($fitness), $fitness, true);
            if ($best === null || $fitness[$index] > $best['fitness']) {
                $best = $results[$index] + ['genome' => $population[$index], 'generation' => $number];
            }

            if ($number % 10 === 0 || $number === 1) {
                $finished = count(array_filter(array_column($results, 'finished')));
                $this->line(sprintf('gen %3d  best %7.1f  avg %7.1f  finished %2d', $number, max($fitness), array_sum($fitness) / count($fitness), $finished));
            }

            $population = $this->evolution($seed + $number)->nextGeneration($population, $fitness);
        }

        $output = [
            'track' => $track,
            'hidden' => $hidden,
            'seed' => $seed,
            'generation' => $best['generation'],
            'fitness' => $best['fitness'],
            'finished' => $best['finished'],
            'steps' => $best['steps'],
            // Full precision: a rounded genome drives a slightly different path (see PretrainedModelTest).
            'genome' => $best['genome'],
        ];
        $filename = (string) $this->option('output');
        if ($filename === '') {
            $filename = database_path('data/'.($circuit['starter'] ?? $track.'.json'));
        }
        file_put_contents($filename, json_encode($output, JSON_PRETTY_PRINT)."\n");

        $this->info(sprintf('Saved best car from generation %d (fitness %.1f, finished: %s).', $best['generation'], $best['fitness'], $best['finished'] ? 'yes' : 'no'));

        return self::SUCCESS;
    }

    /** A circuit grid: the .txt cells plus the terrain heights when the circuit has them. */
    private function circuitGrid(array $circuit): TrackGrid
    {
        $grid = TrackGrid::fromText(file_get_contents(database_path('data/tracks/'.$circuit['file'])));
        if (isset($circuit['heights'])) {
            $heights = json_decode(file_get_contents(database_path('data/tracks/'.$circuit['heights'])), true, flags: JSON_THROW_ON_ERROR);
            $grid = new TrackGrid($grid->width(), $grid->height(), $grid->cells(), $heights);
        }

        return $grid;
    }

    /** A new Randomizer for each generation, seeded with seed + generation number (see docs/architektura.md). */
    private function evolution(int $seed): Evolution
    {
        return new Evolution(
            new Randomizer(new Mt19937($seed)),
            (float) $this->option('mutation-rate'),
            (float) $this->option('mutation-strength'),
            config('neuro.elite_count'),
            config('neuro.tournament_size'),
        );
    }

    private function firstPopulation(int $seed, int $size, int $genomeLength): array
    {
        $evolution = $this->evolution($seed);
        $population = [];

        for ($i = 0; $i < $size; $i++) {
            $population[] = $evolution->randomGenome($genomeLength);
        }

        return $population;
    }
}
