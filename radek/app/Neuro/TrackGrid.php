<?php

declare(strict_types=1);

namespace App\Neuro;

/**
 * The track as a grid of cells. Cell (x, y) is the character at index y·width + x.
 *
 * .  grass    #  road    s  slick    m  mud    i  ice
 * U/D upper/lower approach, X both roads overlap without connecting.
 * w  water    b  bridge  F  finish
 */
final class TrackGrid
{
    private const CELL_TYPES = '.#smiwbFUDX';

    /** Cells a car can drive on, also sent to the canvas scripts that draw sensor rays. */
    public const DRIVABLE = '#smibF';

    /** BFS result: steps to the nearest finish cell for every cell, -1 = unreachable. */
    private ?array $distances = null;

    /**
     * @param  array{every: int, w: int, h: int, dm: list<int>}|null  $heights
     */
    public function __construct(
        private int $width,
        private int $height,
        private string $cells,
        private ?array $heights = null,
    ) {
        if (strlen($cells) !== $width * $height) {
            throw new \InvalidArgumentException('Cell count does not match grid dimensions.');
        }

        // strspn = length of the prefix made only of allowed characters.
        if (strspn($cells, self::CELL_TYPES) !== strlen($cells)) {
            throw new \InvalidArgumentException('Grid contains an unknown cell.');
        }
    }

    /** Builds a grid from text with one row per line (the format of the preset track files). */
    public static function fromText(string $text): self
    {
        $rows = explode("\n", trim($text));

        return new self(strlen($rows[0]), count($rows), implode('', $rows));
    }

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    /** All cells as one string, row by row (the format stored in the database). */
    public function cells(): string
    {
        return $this->cells;
    }

    /** @return array{every: int, w: int, h: int, dm: list<int>}|null */
    public function heights(): ?array
    {
        return $this->heights;
    }

    /** Terrain height in metres at float cell coordinates. */
    public function heightAt(float $x, float $y): float
    {
        $h = $this->heights;
        if ($h === null) {
            return 0.0;
        }

        $every = (int) $h['every'];
        $w = (int) $h['w'];
        $hh = (int) $h['h'];
        $dm = $h['dm'];

        if ($w < 2 || $hh < 2) {
            return 0.0;
        }

        $gx = max(0.0, min($x / $every, $w - 1));
        $gy = max(0.0, min($y / $every, $hh - 1));
        $i = min((int) floor($gx), $w - 2);
        $j = min((int) floor($gy), $hh - 2);
        $fx = $gx - $i;
        $fy = $gy - $j;

        $top = $dm[$j * $w + $i] * (1 - $fx) + $dm[$j * $w + $i + 1] * $fx;
        $bottom = $dm[($j + 1) * $w + $i] * (1 - $fx) + $dm[($j + 1) * $w + $i + 1] * $fx;

        return ($top * (1 - $fy) + $bottom * $fy) / 10;
    }

    /** Steepest grade a car feels; satellite heights spike where two road sections pass close. */
    public const MAX_SLOPE = 0.2;

    /** Slope along the heading, positive uphill, within ±MAX_SLOPE. */
    public function slope(float $x, float $y, float $angle, float $cellMeters): float
    {
        $ahead = $this->heightAt($x + cos($angle), $y + sin($angle));
        $behind = $this->heightAt($x - cos($angle), $y - sin($angle));

        return max(-self::MAX_SLOPE, min(self::MAX_SLOPE, ($ahead - $behind) / (2 * $cellMeters)));
    }

    public function cellAt(int $x, int $y): string
    {
        if (! $this->isInside($x, $y)) {
            return '.';
        }

        return $this->cells[$y * $this->width + $x];
    }

    public function isDrivable(int $x, int $y, ?string $level = null): bool
    {
        $cell = $this->cellAt($x, $y);

        return match ($cell) {
            'U', 'D' => $level === null || $level === $cell,
            'X' => true,
            default => str_contains(self::DRIVABLE, $cell),
        };
    }

    public function isFinish(int $x, int $y): bool
    {
        return $this->cellAt($x, $y) === 'F';
    }

    public function distanceToFinish(int $x, int $y, ?string $level = null): ?int
    {
        if (! $this->isInside($x, $y)) {
            return null;
        }

        // The last step of a crash must not score progress on the other road.
        if ($level !== null && ! $this->isDrivable($x, $y, $level)) {
            return null;
        }
        $this->distances ??= $this->buildDistances();
        $index = $y * $this->width + $x;
        if ($this->cells[$index] === 'X' && $level === 'U') {
            $index += strlen($this->cells);
        }
        $distance = $this->distances[$index] ?? -1;

        return $distance === -1 ? null : $distance;
    }

    /**
     * @return list<string> Czech error messages, empty when the track is valid
     */
    public function validate(int $startX, int $startY): array
    {
        if (! str_contains($this->cells, 'F')) {
            return ['Na trati chybí cíl.'];
        }

        if (! $this->isDrivable($startX, $startY)) {
            return ['Start musí být na silnici.'];
        }

        if ($this->distanceToFinish($startX, $startY) === null) {
            return ['Ze startu se nedá dojet do cíle.'];
        }

        return [];
    }

    private function isInside(int $x, int $y): bool
    {
        return $x >= 0 && $y >= 0 && $x < $this->width && $y < $this->height;
    }

    /**
     * Breadth-first search from all finish cells at once.
     * The queue is a plain array and $head points to the next cell to process.
     */
    private function buildDistances(): array
    {
        $distances = array_fill(0, $this->width * $this->height, -1);
        $queue = [];

        for ($i = 0; $i < strlen($this->cells); $i++) {
            if ($this->cells[$i] === 'F') {
                $distances[$i] = 0;
                $queue[] = $i;
            }
        }

        for ($head = 0; $head < count($queue); $head++) {
            $index = $queue[$head];
            // Only shared cells need a second distance, stored one grid length above the first.
            $size = strlen($this->cells);
            $cell = $this->cells[$index % $size];
            $level = match ($cell) {
                'U', 'D' => $cell,
                'X' => $index >= $size ? 'U' : 'D',
                default => null,
            };
            $x = $index % $this->width;
            $y = intdiv($index % $size, $this->width);

            foreach ([[$x - 1, $y], [$x + 1, $y], [$x, $y - 1], [$x, $y + 1]] as [$nx, $ny]) {
                $next = $ny * $this->width + $nx;

                if (! $this->isDrivable($nx, $ny, $level)) {
                    continue;
                }
                if ($level === 'U' && $this->cells[$next] === 'X') {
                    $next += $size;
                }
                if (($distances[$next] ?? -1) !== -1) {
                    continue;
                }

                $distances[$next] = $distances[$index] + 1;
                $queue[] = $next;
            }
        }

        return $distances;
    }
}
