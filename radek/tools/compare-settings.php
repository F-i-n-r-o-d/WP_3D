<?php

declare(strict_types=1);

// The experiment behind the numbers in the training lab: which setting trains better cars?
//
//   php tools/compare-settings.php            runs every variant and writes resources/lab-results.json
//   php tools/compare-settings.php relu       runs one variant and prints its result as JSON
//
// Every variant changes ONE setting of the baseline (the defaults of the form) and trains the
// same seeds with the same budget: half of the epochs on Lehká, then the same cars on Kaňon.
// What is compared is the overall score at the end, which no variant can cheat: it is counted
// from the drives of the best car on all four preset tracks, not from the variant's own fitness.
// The training goes through TrainingService, the same code the app runs.

use App\Models\Track;
use App\Models\TrainingRun;
use App\Services\TrainingService;

const SEEDS = 20;
// The app seeds generation N of a run with "seed + N", so seeds 1 and 2 would share their
// random numbers one generation apart. Seeds this far apart share nothing.
const SEED_STEP = 1000;
const CARS = 100;
const EPOCHS_PER_TRACK = 30;

const BASELINE = [
    'population_size' => CARS, 'hidden_size' => 6, 'mutation_rate' => 0.1, 'mutation_strength' => 0.5,
    'activation' => 'tanh', 'optimizer' => 'genetic', 'crossover' => 'uniform', 'scoring' => 'distance_time',
    'elite_count' => 2, 'tournament_size' => 3, 'mutation_decay' => 1.0, 'epochs' => 2 * EPOCHS_PER_TRACK,
];

// name => [the field it changes, its value]
const VARIANTS = [
    'baseline' => [],
    'relu' => ['activation' => 'relu'],
    'silu' => ['activation' => 'silu'],
    'sigmoid' => ['activation' => 'sigmoid'],
    'strategy' => ['optimizer' => 'strategy'],
    'random' => ['optimizer' => 'random'],
    'one_point' => ['crossover' => 'one_point'],
    'distance' => ['scoring' => 'distance'],
    'speed' => ['scoring' => 'speed'],
    'no_elites' => ['elite_count' => 0],
    'tournament_7' => ['tournament_size' => 7],
    'decay_97' => ['mutation_decay' => 0.97],
];

$variant = $argv[1] ?? null;

if ($variant === null) {
    compareAll();
} elseif (isset(VARIANTS[$variant])) {
    echo json_encode(runVariant($variant)), "\n";
} else {
    fwrite(STDERR, 'Unknown variant. Choose one of: '.implode(', ', array_keys(VARIANTS))."\n");
    exit(1);
}

/** One variant on every seed: the result of each seed, in the order of the seeds. */
function runVariant(string $variant): array
{
    require __DIR__.'/temp-database.php';

    $service = app(TrainingService::class);
    $easy = Track::where('difficulty', 'easy')->firstOrFail();
    $medium = Track::where('difficulty', 'medium')->firstOrFail();
    $names = Track::pluck('name', 'id');
    $runs = [];

    foreach (range(1, SEEDS) as $number) {
        $seed = $number * SEED_STEP;
        $run = TrainingRun::create(['track_id' => $easy->id, 'seed' => $seed] + VARIANTS[$variant] + BASELINE);
        $service->train($run, EPOCHS_PER_TRACK);
        // The same cars move on, the way the "Kde trénovat" choice on the run page moves them.
        $service->request($run, EPOCHS_PER_TRACK, $medium);
        $service->train($run->fresh(), EPOCHS_PER_TRACK);

        $last = $run->latestGeneration()->first();
        $points = [];
        foreach ($last->scores as $trackId => $drive) {
            $points[$names[$trackId]] = $drive['points'];
        }
        $runs[] = [
            'seed' => $seed,
            'score' => $last->score,
            'points' => $points,
            // The first generation in which any car reached the finish of the first track.
            'first_finish' => $run->generations()->where('track_id', $easy->id)->where('finished_count', '>', 0)->min('number'),
        ];
    }

    return $runs;
}

/** Runs every variant in its own PHP process at once, then writes and prints the summary. */
function compareAll(): void
{
    $processes = [];
    foreach (array_keys(VARIANTS) as $variant) {
        $processes[$variant] = proc_open([PHP_BINARY, __FILE__, $variant], [1 => ['pipe', 'w']], $pipes);
        $outputs[$variant] = $pipes[1];
    }

    $results = [];
    foreach ($processes as $variant => $process) {
        $runs = json_decode(stream_get_contents($outputs[$variant]), true);
        if (proc_close($process) !== 0 || ! is_array($runs)) {
            throw new RuntimeException("Variant {$variant} failed.");
        }
        $results[$variant] = summary($runs) + ['changes' => VARIANTS[$variant]];
    }

    $file = __DIR__.'/../resources/lab-results.json';
    file_put_contents($file, json_encode([
        'seeds' => SEEDS, 'cars' => CARS, 'epochs_per_track' => EPOCHS_PER_TRACK,
        'tracks' => ['Lehká', 'Kaňon'],
        'variants' => $results,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");

    printf("%d seeds | %d cars | %d epochs on Lehká, then %d on Kaňon\n\n", SEEDS, CARS, EPOCHS_PER_TRACK, EPOCHS_PER_TRACK);
    printf("%-14s %7s %7s %7s %7s  %-9s %s\n", 'variant', 'score', 'spread', 'min', 'max', 'finished', 'points per track');
    foreach ($results as $variant => $row) {
        $tracks = [];
        foreach ($row['points'] as $name => $points) {
            $tracks[] = sprintf('%s %.1f', $name, $points);
        }
        printf("%-14s %7.1f %7.1f %7.1f %7.1f  %2d and %2d  %s\n", $variant, $row['score'], $row['spread'], $row['min'], $row['max'],
            $row['finished']['Lehká'], $row['finished']['Kaňon'], implode(', ', $tracks));
    }
    echo "\nWritten to resources/lab-results.json\n";
}

/** Averages over the seeds of one variant. */
function summary(array $runs): array
{
    $scores = array_column($runs, 'score');
    $points = [];
    $finished = [];
    foreach (array_keys($runs[0]['points']) as $name) {
        $onTrack = array_map(fn (array $run) => $run['points'][$name], $runs);
        $points[$name] = round(array_sum($onTrack) / count($onTrack), 1);
        // 50 points and more mean the car reached the finish (Scoreboard::points()).
        $finished[$name] = count(array_filter($onTrack, fn (float $value) => $value >= 50));
    }
    $firstFinishes = array_filter(array_column($runs, 'first_finish'), fn ($number) => $number !== null);

    $mean = array_sum($scores) / count($scores);
    // The sample standard deviation: how far the seeds lie from their average.
    $spread = sqrt(array_sum(array_map(fn (float $score) => ($score - $mean) ** 2, $scores)) / (count($scores) - 1));

    return [
        'score' => round($mean, 1),
        'spread' => round($spread, 1),
        'min' => min($scores),
        'max' => max($scores),
        // The score of every seed, so the averages can be checked.
        'scores' => $scores,
        'points' => $points,
        'finished' => $finished,
        // In how many epochs the first car reached the finish of Lehká, averaged over the seeds where one did.
        'first_finish' => $firstFinishes === [] ? null : round(array_sum($firstFinishes) / count($firstFinishes), 1),
    ];
}
