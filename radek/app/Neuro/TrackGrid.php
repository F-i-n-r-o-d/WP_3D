<?php

declare(strict_types=1);

namespace App\Neuro;

/**
 * The track as a grid of cells. Cell (x, y) is the character at index y·width + x.
 *
 * .  grass    #  road    m  mud    i  ice
 * w  water    b  bridge  F  finish
 */
final class TrackGrid
{
    private const CELL_TYPES = '.#miwbF';

    /** Cells a car can drive on, also sent to the canvas scripts that draw sensor rays. */
    public const DRIVABLE = '#mibF';

    /** BFS result: steps to the nearest finish cell for every cell, -1 = unreachable. */
    private ?array $distances = null;

    public function __construct(
        private int $width,
        private int $height,
        private string $cells,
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

    public function cellAt(int $x, int $y): string
    {
        if (! $this->isInside($x, $y)) {
            return '.';
        }

        return $this->cells[$y * $this->width + $x];
    }

    public function isDrivable(int $x, int $y): bool
    {
        return str_contains(self::DRIVABLE, $this->cellAt($x, $y));
    }

    public function isFinish(int $x, int $y): bool
    {
        return $this->cellAt($x, $y) === 'F';
    }

    public function distanceToFinish(int $x, int $y): ?int
    {
        if (! $this->isInside($x, $y)) {
            return null;
        }

        $this->distances ??= $this->buildDistances();
        $distance = $this->distances[$y * $this->width + $x];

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
            $x = $index % $this->width;
            $y = intdiv($index, $this->width);

            foreach ([[$x - 1, $y], [$x + 1, $y], [$x, $y - 1], [$x, $y + 1]] as [$nx, $ny]) {
                $next = $ny * $this->width + $nx;

                if (! $this->isDrivable($nx, $ny) || $distances[$next] !== -1) {
                    continue;
                }

                $distances[$next] = $distances[$index] + 1;
                $queue[] = $next;
            }
        }

        return $distances;
    }
}
