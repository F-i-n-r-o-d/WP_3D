<?php

namespace Tests\Feature;

use App\Models\Track;
use Tests\TestCase;

final class TrackRecordTest extends TestCase
{
    public function test_a_built_in_track_has_its_record(): void
    {
        $this->assertSame(345, (new Track(['name' => 'Monza']))->recordSteps());
    }

    public function test_a_players_own_track_has_no_record(): void
    {
        $track = new Track(['name' => 'Monza']);
        $track->user_id = 7;

        $this->assertNull($track->recordSteps());
    }

    public function test_an_unknown_track_has_no_record(): void
    {
        $this->assertNull((new Track(['name' => 'Nowhere']))->recordSteps());
    }
}
