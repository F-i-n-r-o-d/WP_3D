<?php

namespace App\Services;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Neuro\Simulation;

class StarterTrial
{
    /** Run each available public starter once on this layout, using its saved weights. */
    public function onTrack(Track $track): array
    {
        $starters = TrainingRun::query()->whereNull('user_id')
            // The track of a starter is a track it was pretrained on; an exam track is not one.
            ->whereHas('track', fn ($query) => $query->where('is_public', true)->whereNotNull('difficulty')->trainable())
            ->has('generations')->with(['track', 'latestGeneration'])->orderBy('id')->get();

        $grid = $track->grid();
        $rows = [];
        foreach ($starters as $starter) {
            $simulation = new Simulation($grid, $track->start_x, $track->start_y, $track->start_angle, $starter->hidden_size, $track->simConfig());
            [$car] = $simulation->run([$starter->latestGeneration->genomes[0]]);
            $rows[] = [
                'id' => $starter->id,
                'name' => $starter->track->name,
                'finished' => $car['finished'],
                'steps' => $car['steps'],
                'fitness' => $car['fitness'],
            ];
        }
        usort($rows, fn ($a, $b) => $b['finished'] <=> $a['finished'] ?: $b['fitness'] <=> $a['fitness']);

        return $rows;
    }
}
