<?php

namespace Database\Seeders;

use App\Models\Track;
use App\Neuro\TrackGrid;
use Illuminate\Database\Seeder;

/**
 * The real circuits of the campaign, drawn by database/data/tracks/import-circuits.php.
 * They start without a pretrained car, laps or records. Seeding again updates the geometry
 * and keeps everything players made on them.
 */
class CircuitSeeder extends Seeder
{
    /** The circuit a campaign ends on. Nobody trains there. */
    public const EXAM = 'nordschleife';

    public function run(): void
    {
        $circuits = json_decode(file_get_contents(database_path('data/tracks/circuits.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($circuits as $key => $circuit) {
            $grid = TrackGrid::fromText(file_get_contents(database_path('data/tracks/'.$circuit['file'])));

            $errors = $grid->validate($circuit['start_x'], $circuit['start_y']);
            if ($errors !== []) {
                throw new \RuntimeException("Circuit '$key' is invalid: ".implode(' ', $errors));
            }

            $track = Track::firstOrNew(['circuit' => $key, 'user_id' => null]);
            $track->fill([
                'name' => $circuit['name'],
                'is_public' => true,
                'width' => $grid->width(),
                'height' => $grid->height(),
                'cells' => $grid->cells(),
                'start_x' => $circuit['start_x'],
                'start_y' => $circuit['start_y'],
                'start_angle' => $circuit['start_angle'],
            ]);
            $track->circuit = $key;
            $track->is_exam = $key === self::EXAM;
            $track->max_steps = $circuit['max_steps'];
            $track->difficulty = $circuit['difficulty'] ?? null;
            if (isset($circuit['heights'])) {
                $track->heights = json_decode(
                    file_get_contents(database_path('data/tracks/'.$circuit['heights'])),
                    true,
                    flags: JSON_THROW_ON_ERROR,
                );
            }
            $track->save();
        }
    }
}
