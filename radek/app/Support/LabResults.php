<?php

namespace App\Support;

use App\Models\TrainingRun;

/**
 * What the settings experiment measured (tools/compare-settings.php writes resources/lab-results.json).
 * Every variant of the experiment changed one setting of the default recipe and trained the same
 * seeds, so each choice of the lab can show the score the cars reached with it.
 */
class LabResults
{
    /** How the experiment was run: seeds, cars, epochs_per_track, tracks. Empty when it was not run. */
    public array $setup = [];

    /** [variant name => its averages and the one setting it changed]. */
    private array $variants = [];

    public function __construct(?string $file = null)
    {
        $file ??= resource_path('lab-results.json');
        if (! is_file($file)) {
            return;
        }

        $data = json_decode(file_get_contents($file), true);
        $this->variants = $data['variants'] ?? [];
        unset($data['variants']);
        $this->setup = $data ?? [];
    }

    /** The result of the default recipe, or null when the experiment was not run. */
    public function baseline(): ?array
    {
        foreach ($this->variants as $variant) {
            if ($variant['changes'] === []) {
                return $variant;
            }
        }

        return null;
    }

    /**
     * The result with $field set to $value: the variant that changed exactly that,
     * the baseline when $value is the default of a run, null when it was not measured.
     */
    public function for(string $field, mixed $value): ?array
    {
        foreach ($this->variants as $variant) {
            if (array_keys($variant['changes']) === [$field] && self::same($variant['changes'][$field], $value)) {
                return $variant;
            }
        }

        return self::same((new TrainingRun)->getAttribute($field), $value) ? $this->baseline() : null;
    }

    /**
     * 'better' or 'worse' when the variant differs from the baseline by more than chance, null otherwise.
     * Both trained the same seeds, so we compare seed by seed: d = variant score - baseline score.
     * The mean of d is the measured difference; its standard error is sd(d) / sqrt(seeds).
     * A difference over twice the standard error is real with about 95 % confidence
     * (example: +5.4 points with error 2.4 is real, -7.8 with error 4.0 is still chance).
     */
    public function verdict(array $variant): ?string
    {
        $base = $this->baseline()['scores'] ?? [];
        $scores = $variant['scores'];
        $n = count($scores);
        if ($n < 2 || $n !== count($base)) {
            return null;
        }

        $d = array_map(fn ($a, $b) => $a - $b, $scores, $base);
        $mean = array_sum($d) / $n;
        $variance = array_sum(array_map(fn ($x) => ($x - $mean) ** 2, $d)) / ($n - 1);
        $error = sqrt($variance / $n);

        if (abs($mean) <= 2 * $error) {
            return null;
        }

        return $mean > 0 ? 'better' : 'worse';
    }

    /**
     * The same setting value, whether it is a number from the file (0.97) or text from the form ("0.97").
     * Not ==, because in PHP 0 == null and "relu" == true.
     */
    private static function same(mixed $a, mixed $b): bool
    {
        return is_numeric($a) && is_numeric($b) ? (float) $a === (float) $b : $a === $b;
    }

    /** A score the way the app prints numbers: "67,2". */
    public static function points(float $score): string
    {
        return number_format($score, 1, ',', ' ');
    }
}
