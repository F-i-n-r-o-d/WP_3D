<?php

namespace App\Services;

use App\Models\Generation;
use App\Models\TrainingRun;
use App\Neuro\Evolution;
use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Connects the database to the plain-PHP core: loads a run, evolves it, saves the generations.
 */
class TrainingService
{
    /**
     * Trains $count more generations and returns them.
     *
     * @return list<Generation>
     */
    public function train(TrainingRun $run, int $count): array
    {
        $simulation = $this->simulation($run);
        $created = [];

        // All generations of one request are saved together or not at all.
        DB::transaction(function () use ($run, $count, $simulation, &$created) {
            TrainingRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            $previous = $run->latestGeneration()->first();
            for ($i = 0; $i < $count; $i++) {
                $number = $previous === null ? 1 : $previous->number + 1;
                $genomes = $previous === null
                    ? $this->firstPopulation($run)
                    : $this->evolution($run, $number)->nextGeneration($previous->genomes, $this->fitness($previous, $simulation));

                $previous = $this->evaluate($run, $simulation, $number, $genomes);
                $created[] = $previous;
            }
        });

        return $created;
    }

    /**
     * Drives every car of one generation again and records the paths for the canvas replay.
     * Nothing is stored: the simulation is deterministic, so the drive is always the same.
     */
    public function replay(TrainingRun $run, Generation $generation): array
    {
        return $this->simulation($run)->run($generation->genomes, recordPaths: true);
    }

    /** Replays only the highest-scoring car across the run for the race. */
    public function opponent(TrainingRun $run): ?array
    {
        $generation = $run->generations()->reorder('best_fitness', 'desc')->orderBy('number')->first();
        if ($generation === null) {
            return null;
        }

        $simulation = $this->simulation($run);
        $genome = $generation->bestGenome($this->fitness($generation, $simulation));
        [$car] = $simulation->run([$genome], recordPaths: true);

        return [
            'generation' => $generation->number,
            'path' => $car['path'],
            'finished' => $car['finished'],
            'steps' => $car['steps'],
        ];
    }

    /** Old generations saved before per-car fitness was stored can be evaluated again. */
    private function fitness(Generation $generation, Simulation $simulation): array
    {
        return $generation->fitness ?? array_column($simulation->run($generation->genomes), 'fitness');
    }

    private function evaluate(TrainingRun $run, Simulation $simulation, int $number, array $genomes): Generation
    {
        $results = $simulation->run($genomes);
        $fitness = array_column($results, 'fitness');
        $finishedSteps = [];

        foreach ($results as $result) {
            if ($result['finished']) {
                $finishedSteps[] = $result['steps'];
            }
        }

        return $run->generations()->create([
            'number' => $number,
            'genomes' => $genomes,
            'fitness' => $fitness,
            'best_fitness' => max($fitness),
            'avg_fitness' => array_sum($fitness) / count($fitness),
            'finished_count' => count($finishedSteps),
            'best_time' => $finishedSteps === [] ? null : min($finishedSteps),
        ]);
    }

    /**
     * Generation 1: mutated copies of the parent run's best car (transfer, F16),
     * otherwise random weights.
     */
    private function firstPopulation(TrainingRun $run): array
    {
        $evolution = $this->evolution($run, 1);
        $parent = $run->parent;
        $parentGeneration = $parent?->latestGeneration;
        $population = [];

        if ($parentGeneration !== null && $parent->hidden_size !== $run->hidden_size) {
            throw new \InvalidArgumentException('A brain can only be transferred to a run with the same hidden layer size.');
        }

        $starter = $parentGeneration === null
            ? null
            : $parentGeneration->bestGenome($this->fitness($parentGeneration, $this->simulation($parent)));

        for ($i = 0; $i < $run->population_size; $i++) {
            if ($starter === null) {
                $population[] = $evolution->randomGenome($this->genomeLength($run));
            } elseif ($i === 0) {
                $population[] = $starter;
            } else {
                $population[] = $evolution->mutate($starter);
            }
        }

        return $population;
    }

    /** A new Randomizer for every generation: seed + generation number (docs/architektura.md). */
    private function evolution(TrainingRun $run, int $number): Evolution
    {
        return new Evolution(
            new Randomizer(new Mt19937($run->seed + $number)),
            $run->mutation_rate,
            $run->mutation_strength,
            config('neuro.elite_count'),
            config('neuro.tournament_size'),
        );
    }

    private function simulation(TrainingRun $run): Simulation
    {
        $track = $run->track;

        return new Simulation($track->grid(), $track->start_x, $track->start_y, $track->start_angle, $run->hidden_size, config('neuro'));
    }

    private function genomeLength(TrainingRun $run): int
    {
        return NeuralNetwork::genomeLength(config('neuro.inputs'), $run->hidden_size, config('neuro.outputs'));
    }
}
