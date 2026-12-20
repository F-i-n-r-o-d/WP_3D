<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\User;
use App\Services\Scoreboard;
use Database\Seeders\CircuitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CircuitSeederTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array<string, mixed>> */
    private function circuits(): array
    {
        return json_decode(
            file_get_contents(database_path('data/tracks/circuits.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public function test_seeding_twice_keeps_exactly_one_track_per_circuit(): void
    {
        $this->seed(CircuitSeeder::class);
        $this->seed(CircuitSeeder::class);

        $circuits = $this->circuits();
        $tracks = Track::whereNotNull('circuit')->get();

        $this->assertCount(count($circuits), $tracks);
        $this->assertEqualsCanonicalizing(array_keys($circuits), $tracks->pluck('circuit')->all());

        foreach ($circuits as $key => $circuit) {
            $track = $tracks->firstWhere('circuit', $key);

            $this->assertNotNull($track, "Circuit '$key' is missing.");
            $this->assertNull($track->user_id);
            $this->assertTrue($track->is_public);
            $this->assertSame($circuit['max_steps'], $track->max_steps, "Circuit '$key' has the wrong step limit.");
            $this->assertSame($key === CircuitSeeder::EXAM, $track->is_exam, "Circuit '$key' has the wrong exam flag.");
            $this->assertSame($circuit['difficulty'] ?? null, $track->difficulty, "Circuit '$key' has the wrong difficulty.");
        }

        $redBull = $tracks->firstWhere('circuit', 'red-bull-ring');
        $this->assertSame('easy', $redBull->difficulty);
        $this->assertIsArray($redBull->heights);
        $this->assertArrayHasKey('every', $redBull->heights);
        $this->assertArrayHasKey('w', $redBull->heights);
        $this->assertArrayHasKey('h', $redBull->heights);
        $this->assertArrayHasKey('dm', $redBull->heights);
    }

    public function test_suzuka_opens_with_two_road_levels_and_no_training_or_record(): void
    {
        $this->seed(CircuitSeeder::class);
        $track = Track::trainable()->where('circuit', 'suzuka')->sole();
        $canvas = $track->forCanvas();

        $this->assertFalse($track->trainingRuns()->exists());
        $this->assertFalse($track->raceLaps()->exists());
        $this->assertFalse(Track::records()->has($track->id));
        $this->assertEqualsCanonicalizing(['D', 'U', 'X'], array_values(array_unique($canvas['levels'])));
        $this->assertStringNotContainsString('X', $canvas['cells']);
        $grid = $track->grid();
        $x = (int) $canvas['bridge']['x'];
        $y = (int) $canvas['bridge']['y'];
        $this->assertSame('X', $grid->cellAt($x, $y));
        $this->assertGreaterThan(500, $grid->distanceToFinish($x, $y, 'D') - $grid->distanceToFinish($x, $y, 'U'));
    }

    public function test_only_the_nordschleife_is_the_exam(): void
    {
        $this->seed(CircuitSeeder::class);

        $this->assertTrue(Track::where('circuit', CircuitSeeder::EXAM)->sole()->is_exam);
        $this->assertSame(
            [CircuitSeeder::EXAM],
            Track::whereNotNull('circuit')->where('is_exam', true)->pluck('circuit')->all(),
        );
    }

    public function test_circuits_do_not_count_towards_the_scoreboard(): void
    {
        $this->seed(CircuitSeeder::class);

        $scored = Scoreboard::tracks();

        $this->assertNotEmpty($scored);
        $this->assertTrue($scored->every(fn (Track $track) => $track->difficulty !== null));
        $this->assertEqualsCanonicalizing(
            Track::whereNotNull('difficulty')->pluck('id')->all(),
            $scored->pluck('id')->all(),
        );
    }

    public function test_circuits_have_their_own_section_not_the_community_list(): void
    {
        $this->seed(CircuitSeeder::class);

        $community = new Track([
            'name' => 'Okruh hráče',
            'is_public' => true,
            'width' => 10,
            'height' => 1,
            'cells' => str_repeat('#', 9).'F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ]);
        $community->user()->associate(User::factory()->create());
        $community->save();

        $response = $this->get(route('tracks.index'))->assertOk();

        $listed = collect($response->viewData('public')->items())->pluck('id')->all();
        $this->assertContains($community->id, $listed);
        $this->assertEmpty(array_intersect($listed, Track::whereNotNull('circuit')->pluck('id')->all()));

        // They get their own section instead, without the exam circuit.
        $this->assertEqualsCanonicalizing(
            Track::whereNotNull('circuit')->where('is_exam', false)->pluck('id')->all(),
            $response->viewData('circuits')->pluck('id')->all(),
        );
    }

    public function test_exam_landmarks_lie_on_the_road_in_lap_order(): void
    {
        $this->seed(CircuitSeeder::class);
        $exam = Track::where('is_exam', true)->firstOrFail();
        $grid = $exam->grid();
        $landmarks = $exam->circuitInfo()['landmarks'] ?? [];

        // The exam result names the last landmark a champion passed, so there must be some.
        $this->assertNotEmpty($landmarks);

        $previous = $grid->distanceToFinish($exam->start_x, $exam->start_y);
        foreach ($landmarks as $landmark) {
            $this->assertTrue($grid->isDrivable($landmark['x'], $landmark['y']), "{$landmark['name']} is off the road.");
            $distance = $grid->distanceToFinish($landmark['x'], $landmark['y']);
            $this->assertNotNull($distance, "{$landmark['name']} cannot reach the finish.");
            $this->assertLessThan($previous, $distance, "{$landmark['name']} is out of lap order.");
            $previous = $distance;
        }
    }

    public function test_only_circuits_have_circuit_info(): void
    {
        $this->seed(CircuitSeeder::class);

        $this->assertSame(20800, Track::where('circuit', 'nordschleife')->firstOrFail()->circuitInfo()['length_m']);
        $this->assertNull((new Track)->circuitInfo());
    }
}
