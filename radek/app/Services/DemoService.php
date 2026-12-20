<?php

namespace App\Services;

use App\Neuro\Evolution;
use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The home page demo: random cars from generation 1 next to the pretrained car (F17)
 * on the easy starter circuit it was trained on. Built from the files in database/data, so it works
 * without a database.
 */
class DemoService
{
    private const RANDOM_CARS = 11;

    private const SEED = 3;

    /** @return array{track: array, cars: list<array>, best: int, generation: int, sensors: array} */
    public function build(): array
    {
        $circuits = json_decode(file_get_contents(database_path('data/tracks/circuits.json')), true, flags: JSON_THROW_ON_ERROR);
        $preset = collect($circuits)->firstOrFail(fn ($circuit) => ($circuit['difficulty'] ?? null) === 'easy');
        $model = json_decode(file_get_contents(database_path('data/'.$preset['starter'])), true, flags: JSON_THROW_ON_ERROR);
        $cells = TrackGrid::fromText(file_get_contents(database_path('data/tracks/'.$preset['file'])));
        $heights = json_decode(file_get_contents(database_path('data/tracks/'.$preset['heights'])), true, flags: JSON_THROW_ON_ERROR);
        $grid = new TrackGrid($cells->width(), $cells->height(), $cells->cells(), $heights);

        $config = ['max_steps' => $preset['max_steps']] + config('neuro');
        $evolution = new Evolution(new Randomizer(new Mt19937(self::SEED)), 0.0, 0.0, 0, 1);
        $length = NeuralNetwork::genomeLength($config['inputs'], $model['hidden'], $config['outputs']);

        // The pretrained car first, so it is car 0.
        $genomes = [$model['genome']];
        for ($i = 0; $i < self::RANDOM_CARS; $i++) {
            $genomes[] = $evolution->randomGenome($length);
        }

        $simulation = new Simulation($grid, $preset['start_x'], $preset['start_y'], $preset['start_angle'], $model['hidden'], $config);
        $cars = array_map(fn ($car) => [
            'finished' => $car['finished'],
            'path' => $car['path'],
        ], $simulation->run($genomes, recordPaths: true));

        return [
            'track' => [
                'width' => $grid->width(),
                'height' => $grid->height(),
                'cells' => $grid->cells(),
                'start_x' => $preset['start_x'],
                'start_y' => $preset['start_y'],
                'start_angle' => $preset['start_angle'],
            ],
            'cars' => $cars,
            'best' => 0,
            'generation' => $model['generation'],
            // Sensor settings, so the replay can draw the best car's rays.
            'sensors' => [
                'angles' => $config['sensor_angles_deg'],
                'range' => $config['sensor_range'],
                'drivable' => TrackGrid::DRIVABLE,
            ],
        ];
    }
}
