<?php

namespace App\Console\Commands;

use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use Illuminate\Console\Command;

class EvaluateStartersCommand extends Command
{
    protected $signature = 'neuro:evaluate-starters';

    protected $description = 'Drive each shipped starter on every preset without training or saving runs';

    public function handle(): int
    {
        $presets = require database_path('data/tracks/presets.php');
        $rows = [];
        $verified = true;
        foreach ($presets as $source => $home) {
            $model = json_decode(file_get_contents(database_path('data/'.$home['starter'])), true, flags: JSON_THROW_ON_ERROR);
            $row = [$home['name']];
            foreach ($presets as $target => $track) {
                $grid = TrackGrid::fromText(file_get_contents(database_path('data/tracks/'.$track['file'])));
                $simulation = new Simulation($grid, $track['start_x'], $track['start_y'], $track['start_angle'], $model['hidden'], config('neuro'));
                [$result] = $simulation->run([$model['genome']]);
                $row[] = $result['finished'] ? $result['steps'].' steps' : 'DNF';
                if ($source === $target && ($model['track'] !== $source || ! $result['finished'] || $result['steps'] !== $model['steps'])) {
                    $verified = false;
                }
            }
            $rows[] = $row;
        }

        $this->table(['Starter', ...array_column($presets, 'name')], $rows);
        $this->line('DNF = did not finish. Each cell is one drive with unchanged weights.');
        if (! $verified) {
            $this->error('A starter no longer reproduces its saved home-track finish.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
