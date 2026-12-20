<?php

namespace App\Services;

use App\Models\Track;
use Illuminate\Support\Collection;

/**
 * The score table of a run: how its best car does on every preset track.
 * A run that trains on one track only scores high there and low everywhere else,
 * so the overall score rewards cars that can drive in general (no overfitting).
 */
class Scoreboard
{
    /** The tracks that count towards the overall score: the presets, easiest first. */
    public static function tracks(): Collection
    {
        // An exam track is never scored on: it is the frozen final test.
        return Track::whereNotNull('difficulty')->whereNull('user_id')->trainable()->easiestFirst()->get();
    }

    /**
     * Points of one drive, 0 to 100. Up to 50 for the share of the track the car drove;
     * a car in the finish gets those 50 and up to 50 more, the faster the lap the more.
     */
    public static function points(bool $finished, int $steps, float $progress, int $maxSteps): float
    {
        if (! $finished) {
            return round(50 * $progress, 1);
        }

        return round(50 + 50 * (1 - $steps / $maxSteps), 1);
    }

    /**
     * The overall score: the average of the points on the preset tracks.
     *
     * @param  array<int, array{points: float}>  $scores  [track id => result of the best car there]
     */
    public static function overall(array $scores, Collection $tracks): ?float
    {
        $points = [];
        foreach ($tracks as $track) {
            if (isset($scores[$track->id])) {
                $points[] = $scores[$track->id]['points'];
            }
        }

        return $points === [] ? null : round(array_sum($points) / count($points), 1);
    }
}
