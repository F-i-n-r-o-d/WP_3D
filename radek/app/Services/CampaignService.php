<?php

namespace App\Services;

use App\Campaign\Plan;
use App\Jobs\TrainCampaignJob;
use App\Models\Campaign;
use App\Models\Generation;
use App\Models\SavedBrain;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Neuro\Simulation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

/**
 * The campaign: a player fixes a plan, the cars train by it in the background, and the final
 * test shows whether they learned to drive or only learned their training tracks by heart.
 */
class CampaignService
{
    /** How many of the best cars of the last generation go to the final test. */
    public const TEST_CARS = 3;

    /** The exam picks its different cars from this best share of the last generation. */
    public const EXAM_POOL = 0.25;

    /** Test tracks drawn from the pool tracks the cars never trained on; the exam tracks come on top. */
    public const TEST_DRAWS = 2;

    /**
     * In the final test a car may take this many times the track's normal step limit:
     * driving slowly is allowed, only crashing or stopping is not.
     */
    public const STEP_FACTOR = 4;

    /** A test replay keeps every 4th position: the Nordschleife at a slow pace is tens of thousands of steps. */
    public const REPLAY_PATH_EVERY = 4;

    public function __construct(private TrainingService $training) {}

    /**
     * The tracks a plan may train on: the ones the app ships with, without the exam track.
     *
     * @return Collection<int, Track>
     */
    public function pool(): Collection
    {
        return Track::query()->trainable()->whereNull('user_id')->orderBy('id')->get();
    }

    /**
     * Starts a campaign: creates its run with everything the plan fixes and queues the training.
     * A player has one campaign in training at a time.
     */
    public function start(User $user, Plan $plan): Campaign
    {
        $pool = $this->pool()->pluck('id')->all();
        if (array_diff($plan->trackIds(), $pool) !== []) {
            throw ValidationException::withMessages(['phases' => 'Na některé z vybraných tratí se v kampani netrénuje.']);
        }

        $saved = SavedBrain::idFromStart($plan->start());
        if ($saved !== null && ! $user->savedBrains()->whereKey($saved)->where('hidden_size', Plan::HIDDEN)->exists()) {
            throw ValidationException::withMessages(['start' => 'Tenhle uložený mozek nemáš.']);
        }

        $busy = ['campaign' => 'Jedna kampaň ti právě trénuje. Počkej, až skončí.'];
        if (Campaign::where('user_id', $user->id)->where('status', Campaign::TRAINING)->exists()) {
            throw ValidationException::withMessages($busy);
        }

        try {
            $campaign = DB::transaction(fn () => $this->create($user, $plan));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages($busy);
        }

        try {
            TrainCampaignJob::dispatch($campaign->id);
        } catch (Throwable $e) {
            // Without a job nothing would ever finish it, and it would block the player's next one.
            (new TrainCampaignJob($campaign->id))->failed($e);

            throw $e;
        }

        return $campaign;
    }

    /**
     * Trains the next generation of the campaign on the track and with the number of cars its
     * plan names for it. False when all generations exist and only the final test is left.
     */
    public function advance(Campaign $campaign): bool
    {
        $run = $campaign->run;
        $next = $run->lastGenerationNumber() + 1;
        if ($next > Plan::GENERATIONS) {
            return false;
        }

        $phase = $campaign->toPlan()->phaseOf($next);
        if ($run->track_id !== $phase['track_id'] || $run->population_size !== $phase['cars']) {
            // A new phase: the run moves to the next track and its population grows or shrinks.
            $run->track()->associate(Track::findTrainable($phase['track_id']));
            $run->population_size = $phase['cars'];
            $run->save();
        }

        // The tracks of the earlier phases drive along, so a new track does not wipe out the old ones.
        $earlier = array_filter($campaign->toPlan()->phases(), fn (array $p) => $p['number'] < $phase['number'] && $p['track_id'] !== $phase['track_id']);
        $rehearse = array_map(fn (int $id) => Track::findTrainable($id), array_values(array_unique(array_column($earlier, 'track_id'))));

        $this->training->train($run, 1, $rehearse);

        return true;
    }

    /**
     * Runs the final test and closes the campaign. Only the generations of the timeline are
     * kept afterwards: a campaign trains up to 18 000 cars, and nobody looks at most of them again.
     */
    public function finish(Campaign $campaign): void
    {
        $run = $campaign->run;
        $final = $run->generations()->where('number', Plan::GENERATIONS)->firstOrFail();

        $exam = $this->exam($campaign, $final);
        $history = $this->history($campaign);

        $keep = [];
        foreach ($campaign->toPlan()->timeline() as $moment) {
            array_push($keep, $moment['start'], $moment['middle'], $moment['end']);
        }

        DB::transaction(function () use ($campaign, $run, $exam, $history, $keep) {
            $campaign->history = $history;
            $campaign->exam = $exam;
            $campaign->clean = $exam['test']['clean'];
            $campaign->test_progress = $exam['test']['progress'];
            $campaign->status = Campaign::FINISHED;
            $campaign->finished_at = now();
            $campaign->save();

            Generation::where('training_run_id', $run->id)->whereNotIn('number', $keep)->delete();
        });
    }

    /**
     * How the training went, one row per generation: where it trained, with how many cars and
     * what mutation strength, how far its best car got (0 to 1) and how many cars finished.
     * While the campaign trains it is read from the generations saved so far.
     *
     * @return list<array{number: int, phase: int, track_id: int, cars: int, strength: float, progress: float, finished: int, best_time: ?int}>
     */
    public function history(Campaign $campaign): array
    {
        if ($campaign->history !== null) {
            return $campaign->history;
        }

        $plan = $campaign->toPlan();
        $schedule = $plan->schedule();

        return Generation::where('training_run_id', $campaign->training_run_id)
            ->orderBy('number')
            ->get(['number', 'track_id', 'finished_count', 'best_time', 'scores'])
            ->map(function (Generation $generation) use ($plan, $schedule) {
                $phase = $plan->phaseOf($generation->number);

                return [
                    'number' => $generation->number,
                    'phase' => $phase['number'],
                    'track_id' => $phase['track_id'],
                    'cars' => $phase['cars'],
                    'strength' => $schedule[$generation->number - 1],
                    // The best car's result on the track it trained on is part of the generation's score table.
                    'progress' => (float) ($generation->scores[$phase['track_id']]['progress'] ?? 0.0),
                    'finished' => $generation->finished_count,
                    'best_time' => $generation->best_time,
                ];
            })
            ->all();
    }

    /**
     * The paths the test cars drove on one track of the final test, driven again on demand
     * (three cars on a long circuit are too much to store with every campaign).
     *
     * @return array{track_id: int, cars: list<array{outcome: string, steps: int, progress: float, path: list<array{float, float, float}>}>}
     */
    public function examReplay(Campaign $campaign, Track $track): array
    {
        $tested = array_column($campaign->exam['tracks'] ?? [], 'track_id');
        if (! in_array($track->id, $tested, true)) {
            throw ValidationException::withMessages(['track' => 'Na této trati se tahle kampaň netestovala.']);
        }

        // updated_at is in the key, so an edited track never shows paths from before the edit.
        $key = "campaign-exam2:{$campaign->id}:{$track->id}:{$track->updated_at?->timestamp}";

        return Cache::remember($key, now()->addDay(), function () use ($campaign, $track) {
            $run = $campaign->run;
            $final = $run->generations()->where('number', Plan::GENERATIONS)->firstOrFail();
            $genomes = array_map(fn (array $car) => $final->genomes[$car['index']], $campaign->exam['cars']);
            $limit = $this->stepLimit($track);
            // Traces use the same simulation as the paths, so row k of a trace is path point k.
            $simulation = $this->simulation($run, $track);

            return [
                'track_id' => $track->id,
                'cars' => array_map(fn (array $drive) => [
                    'outcome' => self::outcome($drive, $limit),
                    'steps' => $drive['steps'],
                    'progress' => round($drive['progress'], 4),
                    'path' => $drive['path'],
                ], $this->drive($run, $track, $genomes, true)),
                'brains' => array_map(fn (array $genome) => [
                    'hidden' => $run->hidden_size,
                    'genome' => array_map(fn (float $w) => round($w, 4), $genome),
                    'trace' => $simulation->trace($genome)['trace'],
                ], $genomes),
            ];
        });
    }

    /**
     * The standings: every player's best finished campaign. More clean finishes on the test
     * tracks win; on a tie, the cars that got further on the test tracks.
     *
     * @return Collection<int, Campaign>
     */
    public function standings(int $limit = 20): Collection
    {
        return Campaign::query()
            ->where('status', Campaign::FINISHED)
            ->with('user')
            ->orderByDesc('clean')
            ->orderByDesc('test_progress')
            ->orderBy('finished_at')
            ->orderBy('id')
            ->get()
            ->unique('user_id')
            ->take($limit)
            ->values();
    }

    /**
     * What the gap between the training tracks and the test tracks says, from the shares of
     * clean finishes (0 to 1) on both:
     * - generalized: the cars also drive tracks they never saw;
     * - overfit: they drive their training tracks and fail on most new ones, they learned them by heart;
     * - underfit: they did not even learn the tracks they trained on;
     * - partial: something in between.
     */
    public static function verdict(float $train, float $test): string
    {
        return match (true) {
            $test >= 0.75 => 'generalized',
            $train < 0.6 => 'underfit',
            // A team that finishes 6 of 9 unseen drives learned to steer, even when it aced all 9 at home.
            $test < 0.5 && $train - $test >= 0.3 => 'overfit',
            default => 'partial',
        };
    }

    /**
     * Keeps the best car of a finished campaign in the player's account, to start later campaigns from.
     *
     * @throws ValidationException when the campaign is not finished or the player has no free slot
     */
    public function saveBrain(Campaign $campaign): SavedBrain
    {
        if (! $campaign->isFinished() || empty($campaign->exam['cars'])) {
            throw ValidationException::withMessages(['campaign' => 'Mozek jde uložit až po závěrečném testu.']);
        }

        try {
            return DB::transaction(fn () => $this->keepBest($campaign));
        } catch (UniqueConstraintViolationException) {
            return SavedBrain::query()->where('user_id', $campaign->user_id)->where('campaign_id', $campaign->id)->firstOrFail();
        }
    }

    private function keepBest(Campaign $campaign): SavedBrain
    {
        $user = User::query()->lockForUpdate()->findOrFail($campaign->user_id);
        $existing = $user->savedBrains()->where('campaign_id', $campaign->id)->first();
        if ($existing !== null) {
            return $existing;
        }
        if ($user->savedBrains()->count() >= SavedBrain::LIMIT) {
            throw ValidationException::withMessages(['brain' => 'Uložit jde jen '.SavedBrain::LIMIT.' mozky. Nejdřív nějaký smaž.']);
        }

        $run = $campaign->run;
        $final = $run->generations()->where('number', Plan::GENERATIONS)->firstOrFail();
        $brain = new SavedBrain([
            'name' => "Z kampaně {$campaign->id}",
            'hidden_size' => $run->hidden_size,
            'genome' => $final->genomes[$campaign->exam['cars'][0]['index']],
        ]);
        $brain->user()->associate($user);
        $brain->campaign()->associate($campaign);
        $brain->save();

        return $brain;
    }

    /** The campaign and its run, with everything the plan fixes written on the run. */
    private function create(User $user, Plan $plan): Campaign
    {
        $first = $plan->phases()[0];

        $run = new TrainingRun([
            'track_id' => $first['track_id'],
            'name' => 'Kampaň',
            'population_size' => $first['cars'],
            'hidden_size' => Plan::HIDDEN,
            'mutation_rate' => Plan::MUTATION_RATE,
            'mutation_strength' => Plan::STRENGTH,
            'seed' => random_int(0, 2_147_483_647),
            'optimizer' => $plan->method(),
            'scoring' => $plan->style(),
            'epochs' => Plan::GENERATIONS,
            'mutation_schedule' => $plan->schedule(),
            'starter' => $plan->start() === 'scratch' ? null : $plan->start(),
        ]);
        $run->user()->associate($user);
        $run->target_generation = Plan::GENERATIONS;
        $run->save();

        $campaign = new Campaign(['plan' => $plan->toArray()]);
        $campaign->user()->associate($user);
        $campaign->run()->associate($run);
        $campaign->save();

        return $campaign;
    }

    /**
     * The cars that take the exam: the best one, then each time the car of the best quarter whose
     * genome lies farthest from those already picked. The top cars of a converged population are
     * near copies that all finish or all crash together; three different good cars show how far
     * the learning really carries (docs/progress.md, 2026-12-19).
     *
     * @return list<int> indexes into the generation
     */
    private function examCars(Generation $final): array
    {
        // By fitness; equal fitness keeps the lower index first.
        $fitness = $final->fitness;
        $order = array_keys($fitness);
        usort($order, fn (int $a, int $b) => $fitness[$b] <=> $fitness[$a] ?: $a <=> $b);
        $pool = array_slice($order, 0, max(self::TEST_CARS, (int) round(count($order) * self::EXAM_POOL)));

        $distance = function (int $a, int $b) use ($final): float {
            $sum = 0.0;
            foreach ($final->genomes[$a] as $i => $weight) {
                $sum += ($weight - $final->genomes[$b][$i]) ** 2;
            }

            return $sum;
        };

        $cars = [$pool[0]];
        while (count($cars) < min(self::TEST_CARS, count($pool))) {
            $next = null;
            $farthest = -1.0;
            foreach (array_diff($pool, $cars) as $candidate) {
                $nearest = min(array_map(fn (int $car) => $distance($candidate, $car), $cars));
                if ($nearest > $farthest) {
                    [$next, $farthest] = [$candidate, $nearest];
                }
            }
            $cars[] = $next;
        }

        return $cars;
    }

    /**
     * The final test: the best cars of the last generation drive every test track once, and the
     * tracks they trained on as well, so the gap between the two is visible.
     *
     * @return array{cars: list<array>, tracks: list<array>, train: array, test: array, verdict: string}
     */
    private function exam(Campaign $campaign, Generation $final): array
    {
        $run = $campaign->run;
        $plan = $campaign->toPlan();

        $cars = $this->examCars($final);
        $genomes = array_map(fn (int $index) => $final->genomes[$index], $cars);

        $tracks = [];
        foreach ($this->trainTracks($plan) as $track) {
            $tracks[] = $this->examine($run, $track, 'train', $genomes);
        }
        foreach ($this->testTracks($run, $plan) as $track) {
            $tracks[] = $this->examine($run, $track, 'test', $genomes);
        }

        $train = $this->tally($tracks, 'train');
        $test = $this->tally($tracks, 'test');

        return [
            'cars' => array_map(fn (int $index) => ['index' => $index, 'fitness' => $final->fitness[$index]], $cars),
            'tracks' => $tracks,
            'train' => $train,
            'test' => $test,
            'verdict' => self::verdict($train['rate'], $test['rate']),
        ];
    }

    /** @return Collection<int, Track> the tracks of the plan, in its order */
    private function trainTracks(Plan $plan): Collection
    {
        $tracks = Track::query()->whereKey($plan->trackIds())->get()->keyBy('id');

        return collect($plan->trackIds())->map(fn (int $id) => $tracks->get($id))->filter()->values();
    }

    /**
     * The tracks of the final test: a few drawn from the pool tracks the cars never trained on,
     * then the exam tracks nobody can train on at all. The draw depends only on the run's seed.
     *
     * @return Collection<int, Track>
     */
    private function testTracks(TrainingRun $run, Plan $plan): Collection
    {
        $unseen = $this->pool()->reject(fn (Track $track) => in_array($track->id, $plan->trackIds(), true))->values()->all();
        $drawn = (new Randomizer(new Mt19937($run->seed)))->shuffleArray($unseen);

        return collect(array_slice($drawn, 0, self::TEST_DRAWS))
            ->sortBy('id')
            ->concat(Track::query()->where('is_exam', true)->whereNull('user_id')->orderBy('id')->get())
            ->values();
    }

    /**
     * One track of the final test: how every test car did on it.
     *
     * @return array{track_id: int, name: string, role: string, max_steps: int, drives: list<array{outcome: string, steps: int, progress: float, landmark: ?string}>}
     */
    private function examine(TrainingRun $run, Track $track, string $role, array $genomes): array
    {
        $limit = $this->stepLimit($track);

        return [
            'track_id' => $track->id,
            'name' => $track->name,
            'role' => $role,
            'max_steps' => $limit,
            'drives' => array_map(fn (array $drive) => [
                'outcome' => self::outcome($drive, $limit),
                'steps' => $drive['steps'],
                'progress' => round($drive['progress'], 4),
                'landmark' => $drive['finished'] ? null : $this->lastLandmark($track, $drive['progress']),
            ], $this->drive($run, $track, $genomes)),
        ];
    }

    /**
     * Drives the cars on a track with the test's long step limit. Built here and not through
     * TrainingService, which refuses an exam track: the final test is the one place that drives it.
     */
    private function drive(TrainingRun $run, Track $track, array $genomes, bool $paths = false): array
    {
        return $this->simulation($run, $track)->run($genomes, $paths);
    }

    /** One test simulation: long step limit and every 4th path point, shared by paths and traces. */
    private function simulation(TrainingRun $run, Track $track): Simulation
    {
        $config = ['max_steps' => $this->stepLimit($track), 'path_every' => self::REPLAY_PATH_EVERY] + $track->simConfig();

        return new Simulation(
            $track->grid(),
            $track->start_x,
            $track->start_y,
            $track->start_angle,
            $run->hidden_size,
            $config,
            $run->activation,
            $run->scoring,
        );
    }

    private function stepLimit(Track $track): int
    {
        return $track->maxSteps() * self::STEP_FACTOR;
    }

    /**
     * How a test drive ended. Only reaching the finish passes, however slowly:
     * crashed = left the road, timeout = still driving when the steps ran out,
     * stalled = stopped getting closer to the finish (stood still or went in circles).
     */
    private static function outcome(array $drive, int $limit): string
    {
        return match (true) {
            $drive['finished'] => 'finished',
            $drive['crashed'] => 'crashed',
            $drive['steps'] >= $limit => 'timeout',
            default => 'stalled',
        };
    }

    /** The last named place of the circuit the car passed before its drive ended, when the circuit has any. */
    private function lastLandmark(Track $track, float $progress): ?string
    {
        $landmarks = $track->circuitInfo()['landmarks'] ?? [];
        if ($landmarks === []) {
            return null;
        }

        $grid = $track->grid();
        $start = $grid->distanceToFinish($track->start_x, $track->start_y) ?? 0;
        // Cells still left to the finish at the car's closest point.
        $left = $start - (int) round($progress * $start);

        $name = null;
        $nearest = PHP_INT_MAX;
        foreach ($landmarks as $landmark) {
            $distance = $grid->distanceToFinish($landmark['x'], $landmark['y']);
            // Passed = further from the finish than the car got; the last one passed is the nearest of them.
            if ($distance !== null && $distance > $left && $distance < $nearest) {
                $nearest = $distance;
                $name = $landmark['name'];
            }
        }

        return $name;
    }

    /**
     * The drives of one kind of track added up.
     *
     * @return array{clean: int, drives: int, rate: float, progress: float}
     */
    private function tally(array $tracks, string $role): array
    {
        $drives = array_merge(...array_column(array_filter($tracks, fn (array $track) => $track['role'] === $role), 'drives'));
        $count = count($drives);
        $clean = count(array_filter($drives, fn (array $drive) => $drive['outcome'] === 'finished'));

        return [
            'clean' => $clean,
            'drives' => $count,
            'rate' => $count === 0 ? 0.0 : round($clean / $count, 4),
            'progress' => $count === 0 ? 0.0 : round(array_sum(array_column($drives, 'progress')) / $count, 4),
        ];
    }
}
