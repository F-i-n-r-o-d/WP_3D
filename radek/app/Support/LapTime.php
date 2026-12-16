<?php

namespace App\Support;

/** Turns simulation steps into the lap time people read: 465 steps → "15,50 s". */
class LapTime
{
    public static function format(?int $steps): string
    {
        if ($steps === null) {
            return '–';
        }

        return number_format($steps / config('neuro.steps_per_second'), 2, ',', ' ').' s';
    }
}
