<?php

namespace App\Console\Commands;

use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use Illuminate\Console\Command;

class EvaluateStartersCommand extends Command
{
    protected $signature = 'neuro:evaluate-starters';

    protected $description = 'Drive each shipped starter on every circuit without training or saving runs';

    public function handle(): int
    {
        $circuits = json_decode(file_get_contents(database_path('data/tracks/circuits.json')), true, flags: JSON_THROW_ON_ERROR);
        $rows = [];
        $verified = true;
        foreach ($circuits as $key => $circuit) {
            if (! isset($circuit['starter']) || ! is_file(database_path('data/'.$circuit['starter']))) {
                continue;
            }
            $model = json_decode(file_get_contents(database_path('data/'.$circuit['starter'])), true, flags: JSON_THROW_ON_ERROR);
            $row = [$circuit['name'] ?? $key];
            foreach ($circuits as $targetKey => $target) {
                $grid = $this->circuitGrid($target);
                $simulationConfig = array_merge(config('neuro'), isset($target['max_steps']) ? ['max_steps' => $target['max_steps']] : []);
                $simulation = new Simulation($grid, $target['start_x'], $target['start_y'], $target['start_angle'], $model['hidden'], $simulationConfig);
                [$result] = $simulation->run([$model['genome']]);
                $row[] = $result['finished'] ? $result['steps'].' steps' : 'DNF';
                if ($key === $targetKey && ($model['track'] !== $key || ! $result['finished'] || $result['steps'] !== $model['steps'])) {
                    $verified = false;
                }
            }
            $rows[] = $row;
        }

        $this->table(['Starter', ...array_column($circuits, 'name')], $rows);
        $this->line('DNF = did not finish. Each cell is one drive with unchanged weights.');
        if (! $verified) {
            $this->error('A starter no longer reproduces its saved home-track finish.');

            return self::FAILURE;
        }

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
}
