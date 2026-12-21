<?php

namespace Tests\Feature;

use App\Neuro\TrackGrid;
use Tests\TestCase;

class SlickZonesTest extends TestCase
{
    public function test_each_circuit_has_slick_zones(): void
    {
        $circuits = json_decode(
            file_get_contents(database_path('data/tracks/circuits.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertNotEmpty($circuits);

        foreach ($circuits as $key => $circuit) {
            $text = file_get_contents(database_path('data/tracks/'.$circuit['file']));
            $grid = TrackGrid::fromText($text);
            $this->assertSame([], $grid->validate($circuit['start_x'], $circuit['start_y']), $key);

            $count = substr_count($text, 's');
            $this->assertGreaterThanOrEqual(20, $count, "$key has too few slick cells.");
            $this->assertLessThanOrEqual(1500, $count, "$key has too many slick cells.");
        }
    }
}
