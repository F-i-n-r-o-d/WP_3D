<?php

namespace App\Campaign;

use App\Models\SavedBrain;
use InvalidArgumentException;
use OutOfRangeException;

/**
 * Everything a player decides before a campaign starts, and nothing can be changed after:
 * which tracks to train on and in what order, how the fixed budget of generations and cars
 * is split between them, where the first cars come from, how they learn and how fast.
 *
 * The budget is the game: 60 generations and 300 cars in total. Many cars on one track
 * learn it by heart; a few cars on three tracks see more of the world but learn each one less.
 */
final class Plan
{
    public const MAX_TRACKS = 3;

    /** Generations (epochs) of the whole campaign, split between the tracks. */
    public const GENERATIONS = 60;

    /** Cars of the whole campaign: the population sizes of the phases add up to this. */
    public const CARS = 300;

    public const MIN_GENERATIONS = 1;

    /** Below this a generation is too small to breed from. */
    public const MIN_CARS = 10;

    /** Where the first generation comes from: random weights, or one of the three mystery brains. A brain the player saved is "saved:<id>" (App\\Models\\SavedBrain). */
    public const STARTS = ['scratch', 'brain_1', 'brain_2', 'brain_3'];

    /** How a generation is made from the one before (the optimizers of App\Neuro\Evolution). */
    public const METHODS = ['genetic', 'strategy', 'policy_gradient', 'random'];

    /** The learning curve: how the mutation strength changes over the 60 generations. */
    public const CURVES = ['constant', 'decay', 'restarts'];

    /** How training scores cars: distance_time, distance, or speed. */
    public const STYLES = ['distance_time', 'distance', 'speed'];

    /** Hidden neurons of every campaign brain: the size the mystery brains were trained with. */
    public const HIDDEN = 8;

    public const MUTATION_RATE = 0.2;

    /** The strength every curve starts from; 'restarts' starts a little higher and falls faster. */
    public const STRENGTH = 0.5;

    private const DECAY = 0.96;

    private const RESTART_STRENGTH = 0.6;

    private const RESTART_DECAY = 0.87;

    private const RESTART_EVERY = 15;

    /** @param list<array{track_id: int, generations: int, cars: int}> $phases */
    private function __construct(
        private readonly string $start,
        private readonly string $method,
        private readonly string $curve,
        private readonly string $style,
        private readonly array $phases,
    ) {}

    /**
     * @param  array{start?: mixed, method?: mixed, curve?: mixed, phases?: mixed}  $data
     *
     * @throws InvalidArgumentException when the plan breaks a rule; the message names it.
     */
    public static function fromArray(array $data): self
    {
        foreach (['start' => self::STARTS, 'method' => self::METHODS, 'curve' => self::CURVES] as $key => $allowed) {
            $savedBrain = $key === 'start' && is_string($data[$key] ?? null) && SavedBrain::idFromStart($data[$key]) !== null;
            if (! $savedBrain && ! in_array($data[$key] ?? null, $allowed, true)) {
                throw new InvalidArgumentException("The plan's {$key} must be one of: ".implode(', ', $allowed).'.');
            }
        }

        $style = $data['style'] ?? 'distance_time';
        if (! in_array($style, self::STYLES, true)) {
            throw new InvalidArgumentException("The plan's style must be one of: ".implode(', ', self::STYLES).'.');
        }

        $phases = $data['phases'] ?? null;
        if (! is_array($phases) || ! array_is_list($phases) || $phases === []) {
            throw new InvalidArgumentException('The plan needs a list of at least one track to train on.');
        }
        if (count($phases) > self::MAX_TRACKS) {
            throw new InvalidArgumentException('The plan may train on at most '.self::MAX_TRACKS.' tracks.');
        }

        $clean = [];
        foreach ($phases as $phase) {
            foreach (['track_id', 'generations', 'cars'] as $key) {
                if (! is_array($phase) || ! is_int($phase[$key] ?? null)) {
                    throw new InvalidArgumentException("Every track of the plan needs a whole number of {$key}.");
                }
            }
            if ($phase['track_id'] < 1) {
                throw new InvalidArgumentException('A track of the plan has no valid id.');
            }
            if ($phase['generations'] < self::MIN_GENERATIONS) {
                throw new InvalidArgumentException('Every track needs at least '.self::MIN_GENERATIONS.' generation.');
            }
            if ($phase['cars'] < self::MIN_CARS) {
                throw new InvalidArgumentException('Every track needs at least '.self::MIN_CARS.' cars.');
            }
            $clean[] = ['track_id' => $phase['track_id'], 'generations' => $phase['generations'], 'cars' => $phase['cars']];
        }

        if (count(array_unique(array_column($clean, 'track_id'))) !== count($clean)) {
            throw new InvalidArgumentException('A track may be in the plan only once.');
        }
        if (array_sum(array_column($clean, 'generations')) !== self::GENERATIONS) {
            throw new InvalidArgumentException('The generations of the plan must add up to exactly '.self::GENERATIONS.'.');
        }
        if (array_sum(array_column($clean, 'cars')) !== self::CARS) {
            throw new InvalidArgumentException('The cars of the plan must add up to exactly '.self::CARS.'.');
        }

        return new self($data['start'], $data['method'], $data['curve'], $style, $clean);
    }

    /** @return array{start: string, method: string, curve: string, style: string, phases: list<array{track_id: int, generations: int, cars: int}>} */
    public function toArray(): array
    {
        return ['start' => $this->start, 'method' => $this->method, 'curve' => $this->curve, 'style' => $this->style, 'phases' => $this->phases];
    }

    public function start(): string
    {
        return $this->start;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function curve(): string
    {
        return $this->curve;
    }

    public function style(): string
    {
        return $this->style;
    }

    /**
     * The phases with their place in the campaign: generations are numbered 1..60 across all tracks.
     *
     * @return list<array{number: int, track_id: int, generations: int, cars: int, first: int, last: int}>
     */
    public function phases(): array
    {
        $phases = [];
        $first = 1;
        foreach ($this->phases as $index => $phase) {
            $last = $first + $phase['generations'] - 1;
            $phases[] = ['number' => $index + 1] + $phase + ['first' => $first, 'last' => $last];
            $first = $last + 1;
        }

        return $phases;
    }

    /**
     * The phase generation $generation is trained in.
     *
     * @return array{number: int, track_id: int, generations: int, cars: int, first: int, last: int}
     */
    public function phaseOf(int $generation): array
    {
        foreach ($this->phases() as $phase) {
            if ($generation >= $phase['first'] && $generation <= $phase['last']) {
                return $phase;
            }
        }

        throw new OutOfRangeException('A campaign has generations 1 to '.self::GENERATIONS.", not {$generation}.");
    }

    /** @return list<int> */
    public function trackIds(): array
    {
        return array_column($this->phases, 'track_id');
    }

    /**
     * The three moments of every phase the player can watch afterwards: its first, middle and last generation.
     *
     * @return list<array{number: int, track_id: int, start: int, middle: int, end: int}>
     */
    public function timeline(): array
    {
        return array_map(fn (array $phase) => [
            'number' => $phase['number'],
            'track_id' => $phase['track_id'],
            'start' => $phase['first'],
            'middle' => $phase['first'] + intdiv($phase['last'] - $phase['first'], 2),
            'end' => $phase['last'],
        ], $this->phases());
    }

    /**
     * The learning curve written out: the mutation strength of generations 1..60.
     * - constant: the same big steps to the end; keeps exploring, never settles.
     * - decay: big steps first, small ones last; settles, but cannot react to a late track change.
     * - restarts: falls fast, and jumps back up at every new track and every 15 generations.
     *
     * @return list<float>
     */
    public function schedule(): array
    {
        $schedule = [];
        foreach ($this->phases() as $phase) {
            for ($n = $phase['first']; $n <= $phase['last']; $n++) {
                $schedule[] = round(match ($this->curve) {
                    'constant' => self::STRENGTH,
                    'decay' => self::STRENGTH * self::DECAY ** ($n - 1),
                    'restarts' => self::RESTART_STRENGTH * self::RESTART_DECAY ** (($n - $phase['first']) % self::RESTART_EVERY),
                }, 6);
            }
        }

        return $schedule;
    }
}
