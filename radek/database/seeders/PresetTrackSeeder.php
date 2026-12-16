<?php

namespace Database\Seeders;

use App\Models\Track;
use App\Neuro\TrackGrid;
use Illuminate\Database\Seeder;

/**
 * Loads the preset tracks from database/data/tracks into the database (F11).
 * Running it again updates the tracks instead of creating duplicates.
 */
class PresetTrackSeeder extends Seeder
{
    public function run(): void
    {
        $presets = require database_path('data/tracks/presets.php');

        foreach ($presets as $difficulty => $preset) {
            $grid = TrackGrid::fromText(file_get_contents(database_path('data/tracks/'.$preset['file'])));

            $errors = $grid->validate($preset['start_x'], $preset['start_y']);
            if ($errors !== []) {
                throw new \RuntimeException("Preset track '$difficulty' is invalid: ".implode(' ', $errors));
            }

            $track = Track::firstOrNew(['difficulty' => $difficulty, 'user_id' => null]);
            $track->fill([
                'name' => $preset['name'],
                'is_public' => true,
                'width' => $grid->width(),
                'height' => $grid->height(),
                'cells' => $grid->cells(),
                'start_x' => $preset['start_x'],
                'start_y' => $preset['start_y'],
                'start_angle' => $preset['start_angle'],
            ]);
            $track->difficulty = $difficulty;
            $track->save();
        }
    }
}
