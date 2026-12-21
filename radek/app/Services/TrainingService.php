<?php

namespace App\Services;

use App\Campaign\MysteryBrains;
use App\Models\Generation;
use App\Models\SavedBrain;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Neuro\Evolution;
use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Connects the database to the plain-PHP core: loads a run, evolves it, saves the generations.
 */
class TrainingService
{
    /** Most generations one run may have, so one run cannot fill the database (about 20 kB each). */
    public const MAX_GENERATIONS = 1000;

    /** Simulations built in this request or job, so a track's grid is prepared once: [key => Simulation]. */
    private array $simulations = [];

    /** The preset tracks of the score table, see scoreTracks(). */
    private ?Collection $scoreTracks = null;

    /**
     * Asks for $count more generations on $track (the track the run stands on when none is named):
     * raises the run's target, never above its epoch budget, and returns it.
     * The training itself happens in TrainRunJob.
     */
    public function request(TrainingRun $run, int $count, ?Track $track = null): int
    {
        // An exam track is the frozen final test, so a run may never be switched onto or trained on it.
        if (($track !== null && $track->is_exam) || ($track === null && $run->track->is_exam)) {
            throw ValidationException::withMessages([
                'track_id' => 'Na této trati se netrénuje, je to zkouška.',
            ]);
        }

        return DB::transaction(function () use ($run, $count, $track) {
            $run = TrainingRun::whereKey($run->id)->lockForUpdate()->firstOrFail();

            // A click while training adds to what is already planned, otherwise to what exists.
            $from = max($run->target_generation, $run->lastGenerationNumber());
            $target = max($from, min($from + $count, $run->epochs, self::MAX_GENERATIONS));

            // The run moves to another track only between trainings, never in the middle of one,
            // and only when there is budget left to train there.
            if ($track !== null && $track->id !== $run->track_id) {
                if ($run->isTraining()) {
                    throw ValidationException::withMessages([
                        'track_id' => 'Auta právě trénují jinde. Počkej, až skončí, nebo trénink zastav.',
                    ]);
                }
                if ($target > $from) {
                    $run->track_id = $track->id;
                }
            }

            $run->target_generation = $target;
            $run->save();

            return $run->target_generation;
        });
    }

    /** "Zastavit": the job finishes the generation it is on and then stops. */
    public function stop(TrainingRun $run): void
    {
        DB::transaction(function () use ($run) {
            $run = TrainingRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            $run->target_generation = $run->lastGenerationNumber();
            $run->save();
        });
    }

    /**
     * Trains $count more generations and returns them. Every car also drives the $rehearse
     * tracks, and its fitness there adds to its fitness on the run's own track: a campaign keeps
     * the cars good at the tracks of its earlier phases instead of forgetting them.
     *
     * @param  iterable<Track>  $rehearse
     * @return list<Generation>
     */
    public function train(TrainingRun $run, int $count, iterable $rehearse = []): array
    {
        $simulation = $this->simulation($run, $run->track);
        $rehearsals = [];
        foreach ($rehearse as $track) {
            $rehearsals[] = $this->simulation($run, $track);
        }
        $created = [];

        // All generations of one request are saved together or not at all.
        DB::transaction(function () use ($run, $count, $simulation, $rehearsals, &$created) {
            TrainingRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            $previous = $run->latestGeneration()->first();
            for ($i = 0; $i < $count; $i++) {
                $number = $previous === null ? 1 : $previous->number + 1;
                $genomes = $previous === null
                    ? $this->firstPopulation($run)
                    // The run's population may have changed since the last generation (a campaign phase).
                    : $this->evolution($run, $number)->nextGeneration($previous->genomes, $this->fitness($run, $previous), $run->population_size);

                $previous = $this->evaluate($run, $simulation, $number, $genomes, $rehearsals);
                $created[] = $previous;
            }
        });

        return $created;
    }

    /**
     * Drives a saved generation again and records the paths, plus what the best car's network
     * saw and did at every path point. The result depends only on the genomes and the track
     * layout, so it is cached for a day under a key that contains both.
     *
     * @return array{cars: list<array>, best: int, brain: array{hidden: int, genome: list<float>, trace: list<list<float>>}}
     */
    public function replay(TrainingRun $run, Generation $generation, ?Track $track = null): array
    {
        // Without a named track the generation drives where it was trained.
        $track ??= $generation->trainedOn();
        $layout = $this->layout($track);
        $key = "replay4:{$run->id}:{$generation->number}:{$layout}";

        return Cache::remember($key, now()->addDay(), function () use ($run, $generation, $track) {
            $simulation = $this->simulation($run, $track);

            // Only the best cars are driven again with their paths: a thousand paths would be
            // megabytes of JSON. arsort() keeps the lower car number first on equal fitness.
            $fitness = $this->fitness($run, $generation, $track);
            arsort($fitness);
            $shown = array_slice(array_keys($fitness), 0, config('neuro.replay_cars'));
            sort($shown);

            $cars = [];
            foreach ($shown as $id) {
                [$car] = $simulation->run([$generation->genomes[$id]], recordPaths: true);
                $cars[] = ['id' => $id] + $car;
            }

            $scores = array_column($cars, 'fitness');
            $best = array_search(max($scores), $scores, true);
            $bestGenome = $generation->genomes[$cars[$best]['id']];

            return [
                'cars' => $cars,
                'best' => $best,
                'brain' => [
                    'hidden' => $run->hidden_size,
                    'genome' => array_map(fn (float $w) => round($w, 4), $bestGenome),
                    'trace' => $simulation->trace($bestGenome)['trace'],
                ],
            ];
        });
    }

    /**
     * Every car of a generation as a thin path, so the page can draw the whole swarm, up to a
     * thousand cars at once. Only every few path points are kept, each as two whole numbers
     * (tenths of a cell), so a thousand paths stay a few hundred kilobytes.
     *
     * @return list<array{finished: bool, last: int, path: list<int>}> path = [x0, y0, x1, y1, ...],
     *                                                                 last = the car's last full path point
     */
    public function swarm(TrainingRun $run, Generation $generation, ?Track $track = null): array
    {
        $track ??= $generation->trainedOn();
        $every = config('neuro.swarm_every');
        $key = "swarm:{$run->id}:{$generation->number}:{$every}:".$this->layout($track);

        return Cache::remember($key, now()->addDay(), function () use ($run, $generation, $every, $track) {
            $simulation = $this->simulation($run, $track);
            $swarm = [];

            // One car at a time: its full path is thinned and thrown away before the next car drives.
            foreach ($generation->genomes as $genome) {
                [$car] = $simulation->run([$genome], recordPaths: true);
                $last = count($car['path']) - 1;
                $thin = [];

                foreach ($car['path'] as $i => [$x, $y]) {
                    if ($i % $every === 0 || $i === $last) {
                        $thin[] = (int) round($x * 10);
                        $thin[] = (int) round($y * 10);
                    }
                }

                $swarm[] = ['finished' => $car['finished'], 'last' => $last, 'path' => $thin];
            }

            return $swarm;
        });
    }

    /**
     * The fastest lap any training has driven on this track, with its path. It is the ghost
     * that every run on the track chases. Null while no car has reached the finish.
     *
     * @return array{steps: int, path: list<array>, generation: int, run: int, holder: string}|null
     */
    public function record(Track $track): ?array
    {
        $generation = Generation::where('track_id', $track->id)
            ->whereNotNull('best_time')
            ->orderBy('best_time')->orderBy('id')
            ->first();
        if ($generation === null) {
            return null;
        }

        $run = $generation->trainingRun;
        $layout = $this->layout($track);

        return Cache::remember("record:{$generation->id}:{$layout}", now()->addDay(), function () use ($run, $generation, $track) {
            $simulation = $this->simulation($run, $track);
            $genome = $generation->bestGenome($this->fitnessHere($run, $generation));
            [$car] = $simulation->run([$genome], recordPaths: true);

            // The track may have been edited since that lap was driven.
            if (! $car['finished']) {
                return null;
            }

            return [
                'steps' => $car['steps'],
                'path' => $car['path'],
                'generation' => $generation->number,
                'run' => $run->id,
                'holder' => $run->isPretrained() ? 'startovní model' : $run->user->name,
            ];
        });
    }

    /**
     * How one car of a generation came to be: a copied elite, a bred child (both tournaments,
     * which parent each gene came from, every mutation), or the first generation. Nothing extra
     * is stored: the evolution step is deterministic (seed + generation number), so it is run
     * again from the saved parents and checked against the saved genomes.
     */
    public function lineage(TrainingRun $run, Generation $generation, int $car): array
    {
        $fitness = $this->fitness($run, $generation);
        $result = [
            'generation' => $generation->number,
            'car' => $car,
            'hidden' => $run->hidden_size,
            'genome' => $generation->genomes[$car],
            'fitness' => $fitness[$car],
            'rank' => $this->rank($fitness, $car),
        ];

        $step = $this->evolutionStep($run, $generation);
        if ($step === null) {
            return $result + ['kind' => $generation->number === 1 ? ($run->parent_run_id ? 'transfer' : 'random') : 'unknown'];
        }

        [$entry, $parentGenomes, $parentFitness] = [$step['lineage'][$car], $step['parentGenomes'], $step['parentFitness']];
        $describe = fn (int $i) => ['car' => $i, 'fitness' => $parentFitness[$i], 'rank' => $this->rank($parentFitness, $i)];

        if ($entry['kind'] === 'elite') {
            return $result + ['kind' => 'elite', 'from' => $describe($entry['from'])];
        }

        // Random search: the car was drawn anew, it has no parent.
        if ($entry['kind'] === 'random') {
            return $result + ['kind' => 'random'];
        }

        // Policy gradient: the moved policy itself, or a noisy sample of it. Neither has a parent car.
        if ($entry['kind'] === 'policy' || $entry['kind'] === 'sample') {
            return $result + ['kind' => $entry['kind']];
        }

        $mutations = array_map(fn (array $m) => ['gene' => $m['gene'], 'delta' => round($m['delta'], 4)], $entry['mutations']);

        // Evolution strategy: a mutated copy of one car.
        if ($entry['kind'] === 'mutant') {
            return $result + [
                'kind' => 'mutant',
                'from' => $describe($entry['from']) + ['genome' => $parentGenomes[$entry['from']]],
                'mutations' => $mutations,
            ];
        }

        return $result + [
            'kind' => 'child',
            'parents' => array_map(fn (int $i) => $describe($i) + ['genome' => $parentGenomes[$i]], $entry['parents']),
            'tournaments' => array_map(fn (array $candidates) => array_map($describe, $candidates), $entry['tournaments']),
            'genes' => $entry['genes'],
            'mutations' => $mutations,
        ];
    }

    /**
     * The line of ancestors of one car, newest first: each step goes to the parent it took more
     * from (an elite to its source), until generation 1 or $depth steps.
     *
     * @return list<array{generation: int, car: int, rank: int, kind: string}>
     */
    public function ancestry(TrainingRun $run, Generation $generation, int $car, int $depth = 40): array
    {
        $line = [];

        while ($generation !== null && count($line) < $depth) {
            $fitness = $this->fitness($run, $generation);
            $step = $this->evolutionStep($run, $generation);
            $entry = $step['lineage'][$car] ?? null;
            $line[] = [
                'generation' => $generation->number,
                'car' => $car,
                'rank' => $this->rank($fitness, $car),
                'kind' => $entry['kind'] ?? ($generation->number === 1 ? ($run->parent_run_id ? 'transfer' : 'random') : 'unknown'),
            ];
            // The line ends at generation 1 and at a car that random search drew anew.
            if ($entry === null || $entry['kind'] === 'random') {
                break;
            }

            // An elite and a mutant come from one car, a bred child from the parent it took more from.
            $car = $entry['from'] ?? $this->dominantParent($entry);
            $generation = $step['parent'];
        }

        return $line;
    }

    /**
     * Runs the evolution step that made $generation again. Null for generation 1, a missing
     * parent generation, or when the result no longer matches the saved genomes (for example
     * after the evolution settings in config/neuro.php changed).
     *
     * @return array{lineage: list<array>, parent: Generation, parentGenomes: list<list<float>>, parentFitness: list<float>}|null
     */
    private function evolutionStep(TrainingRun $run, Generation $generation): ?array
    {
        if ($generation->number === 1) {
            return null;
        }

        $parent = $run->generations()->where('number', $generation->number - 1)->first();
        if ($parent === null) {
            return null;
        }

        $parentFitness = $this->fitness($run, $parent);
        $step = $this->evolution($run, $generation->number)
            ->nextGenerationWithLineage($parent->genomes, $parentFitness, count($generation->genomes));
        if ($step['genomes'] != $generation->genomes) {
            return null;
        }

        return ['lineage' => $step['lineage'], 'parent' => $parent, 'parentGenomes' => $parent->genomes, 'parentFitness' => $parentFitness];
    }

    /** The parent whose genes the child took more often; parent A on a tie. */
    private function dominantParent(array $entry): int
    {
        $fromA = substr_count($entry['genes'], 'A');

        return $fromA * 2 >= strlen($entry['genes']) ? $entry['parents'][0] : $entry['parents'][1];
    }

    /** 1 for the best car of a generation; equal fitness keeps the lower index first, as Evolution sorts. */
    private function rank(array $fitness, int $car): int
    {
        $rank = 1;
        foreach ($fitness as $i => $value) {
            if ($value > $fitness[$car] || ($value === $fitness[$car] && $i < $car)) {
                $rank++;
            }
        }

        return $rank;
    }

    /** Replays only the highest-scoring car the run has trained on this track, for the race. */
    public function opponent(TrainingRun $run, Track $track): ?array
    {
        $generation = $run->generations()->where('track_id', $track->id)
            ->reorder('best_fitness', 'desc')->orderBy('number')->first();
        if ($generation === null) {
            return null;
        }

        $simulation = $this->simulation($run, $track);
        $genome = $generation->bestGenome($this->fitnessHere($run, $generation));
        [$car] = $simulation->run([$genome], recordPaths: true);

        return [
            'generation' => $generation->number,
            'path' => $car['path'],
            'finished' => $car['finished'],
            'steps' => $car['steps'],
        ];
    }

    /**
     * The fitness of every car of a generation on $track (the track it trained on when none is
     * named). That one is saved with the generation, in a campaign together with the tracks it
     * rehearsed (train()); any other track is driven now.
     * Generations saved before per-car fitness was stored are driven again as well.
     */
    /**
     * The fitness of every car on the generation's own track alone. A campaign saves fitness summed
     * with the rehearsed tracks, so its best car there may crash on this one; a lap replayed as a
     * record or a race opponent must be the car that is best here.
     */
    private function fitnessHere(TrainingRun $run, Generation $generation): array
    {
        if ($run->campaign()->exists()) {
            return array_column($this->simulation($run, $generation->trainedOn())->run($generation->genomes), 'fitness');
        }

        return $this->fitness($run, $generation);
    }

    private function fitness(TrainingRun $run, Generation $generation, ?Track $track = null): array
    {
        if ($generation->fitness !== null && ($track === null || $track->id === $generation->track_id)) {
            return $generation->fitness;
        }

        return array_column($this->simulation($run, $track ?? $generation->trainedOn())->run($generation->genomes), 'fitness');
    }

    /** @param  list<Simulation>  $rehearsals */
    private function evaluate(TrainingRun $run, Simulation $simulation, int $number, array $genomes, array $rehearsals = []): Generation
    {
        $results = $simulation->run($genomes);
        $fitness = array_column($results, 'fitness');
        foreach ($rehearsals as $rehearsal) {
            foreach ($rehearsal->run($genomes) as $i => $result) {
                $fitness[$i] += $result['fitness'];
            }
        }
        $finishedSteps = [];

        foreach ($results as $result) {
            if ($result['finished']) {
                $finishedSteps[] = $result['steps'];
            }
        }

        $best = array_search(max($fitness), $fitness, true);
        $scores = $this->scores($run, $genomes[$best], $results[$best]);

        return $run->generations()->create([
            'number' => $number,
            'track_id' => $run->track_id,
            'genomes' => $genomes,
            'fitness' => $fitness,
            'best_fitness' => max($fitness),
            'avg_fitness' => array_sum($fitness) / count($fitness),
            'finished_count' => count($finishedSteps),
            'best_time' => $finishedSteps === [] ? null : min($finishedSteps),
            'scores' => $scores,
            'score' => Scoreboard::overall($scores, $this->scoreTracks()),
        ]);
    }

    /**
     * The score table of a generation: its best car is driven once on every preset track and
     * on every track the run has trained on. On the track the generation trained on, the
     * result is already known.
     *
     * @param  list<float>  $genome  the best car of the generation
     * @param  array  $trained  its result on the track the run stands on
     * @return array<int, array{finished: bool, steps: int, progress: float, points: float}> [track id => result]
     */
    private function scores(TrainingRun $run, array $genome, array $trained): array
    {
        $scores = [];

        foreach ($this->boardTracks($run) as $track) {
            $drive = $track->id === $run->track_id ? $trained : $this->simulation($run, $track)->run([$genome])[0];

            $progress = round($drive['progress'], 3);
            $scores[$track->id] = [
                'finished' => $drive['finished'],
                'steps' => $drive['steps'],
                'progress' => $progress,
                'points' => Scoreboard::points($drive['finished'], $drive['steps'], $progress, $track->maxSteps()),
            ];
        }

        return $scores;
    }

    /**
     * The score table of a run for its page: one row per preset track and per track it has
     * trained on, with the result of the newest generation's best car there.
     *
     * @return array{score: float|null, rows: list<array>}
     */
    public function board(TrainingRun $run): array
    {
        $latest = $run->latestGeneration()->first(['id', 'training_run_id', 'number', 'scores', 'score']);
        // How many generations the run has trained on each track: [track id => epochs].
        $trained = $run->generations()->reorder()->groupBy('track_id')
            ->selectRaw('track_id, COUNT(*) as epochs')->pluck('epochs', 'track_id');
        $records = Track::records();
        $presets = $this->scoreTracks();

        $rows = [];
        foreach ($this->boardTracks($run) as $track) {
            $drive = $latest?->scores[$track->id] ?? null;
            $rows[] = [
                'id' => $track->id,
                'name' => $track->name,
                // Only the presets count towards the overall score, so every run is measured on the same tracks.
                'counts' => $presets->contains('id', $track->id),
                'epochs' => (int) ($trained[$track->id] ?? 0),
                'points' => $drive['points'] ?? null,
                'finished' => $drive['finished'] ?? false,
                'steps' => $drive['steps'] ?? null,
                'progress' => $drive['progress'] ?? null,
                'record' => $records[$track->id] ?? null,
            ];
        }

        return ['score' => $latest?->score, 'rows' => $rows];
    }

    /** Every track on a run's score table: the presets, the tracks it has trained on, and the one it stands on. */
    private function boardTracks(TrainingRun $run): Collection
    {
        $trained = $run->generations()->reorder()->distinct()->pluck('track_id');

        // An exam track is never in the board: the score table drives the best car on every
        // listed track, so an exam track would leak into the scores.
        return $this->scoreTracks()
            ->merge(Track::query()->whereKey($trained)->trainable()->get())
            ->push($run->track)
            ->filter(fn (Track $track) => ! $track->is_exam)
            ->unique('id')
            ->values();
    }

    /** The preset tracks of the score table, loaded once per request or job. */
    private function scoreTracks(): Collection
    {
        return clone ($this->scoreTracks ??= Scoreboard::tracks());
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

        $saved = SavedBrain::idFromStart($run->starter);
        if ($saved !== null) {
            // Scoped to the run's owner: a run never starts from somebody else's brain.
            $brain = SavedBrain::query()->where('user_id', $run->user_id)->findOrFail($saved);
            if ($brain->hidden_size !== $run->hidden_size) {
                throw new \InvalidArgumentException('A saved brain fits only a run with its own hidden layer size.');
            }
        } elseif ($run->starter !== null && MysteryBrains::hidden() !== $run->hidden_size) {
            throw new \InvalidArgumentException('A mystery brain fits only a run with its own hidden layer size.');
        }

        $starter = match (true) {
            $saved !== null => $brain->genome,
            $run->starter !== null => MysteryBrains::genome($run->starter),
            $parentGeneration !== null => $parentGeneration->bestGenome($this->fitness($parent, $parentGeneration)),
            default => null,
        };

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

    /**
     * The evolution step that makes generation $number, with the run's own settings.
     * A new Randomizer for every generation: seed + generation number (docs/architektura.md).
     */
    private function evolution(TrainingRun $run, int $number): Evolution
    {
        return new Evolution(
            new Randomizer(new Mt19937($run->seed + $number)),
            $run->mutation_rate,
            // A written-out schedule (a campaign's learning curve) names the strength of every generation.
            // Without one, decay: every generation mutates a little less than the one before.
            (float) ($run->mutation_schedule[$number - 1] ?? $run->mutation_strength * $run->mutation_decay ** ($number - 1)),
            $run->elite_count,
            $run->tournament_size,
            $run->optimizer,
            $run->crossover,
        );
    }

    /**
     * A short fingerprint of the track's layout. It is part of every cache key of a driven
     * path, so an edited track never shows paths from before the edit.
     */
    private function layout(Track $track): string
    {
        return md5("{$track->width}x{$track->height}:{$track->cells}:{$track->start_x},{$track->start_y},{$track->start_angle}");
    }

    /** The run's cars on one track: its network shape, activation and score function, that track's layout. */
    private function simulation(TrainingRun $run, Track $track): Simulation
    {
        // The exam track is never driven automatically.
        if ($track->is_exam) {
            throw ValidationException::withMessages([
                'track_id' => 'Na této trati se netrénuje, je to zkouška.',
            ]);
        }

        $key = "{$run->id}:{$track->id}:".$this->layout($track);

        return $this->simulations[$key] ??= new Simulation(
            $track->grid(),
            $track->start_x,
            $track->start_y,
            $track->start_angle,
            $run->hidden_size,
            $track->simConfig(),
            $run->activation,
            $run->scoring,
        );
    }

    private function genomeLength(TrainingRun $run): int
    {
        return NeuralNetwork::genomeLength(config('neuro.inputs'), $run->hidden_size, config('neuro.outputs'));
    }
}
