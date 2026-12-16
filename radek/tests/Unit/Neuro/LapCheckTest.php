<?php

namespace Tests\Unit\Neuro;

use App\Neuro\LapCheck;
use App\Neuro\TrackGrid;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LapCheckTest extends TestCase
{
    /** Straight road, 9 cells and the finish. Full throttle ('5') reaches the finish on step 18. */
    private function steps(string $inputs): ?int
    {
        $grid = TrackGrid::fromText(str_repeat('#', 9).'F');

        return LapCheck::steps($grid, 0, 0, 0.0, $inputs, config('neuro'));
    }

    public function test_a_lap_that_ends_on_the_finish_counts(): void
    {
        $this->assertSame(18, $this->steps(str_repeat('5', 18)));
    }

    public function test_a_lap_that_stops_before_the_finish_does_not_count(): void
    {
        $this->assertNull($this->steps(str_repeat('5', 17)));
    }

    public function test_keys_after_the_finish_are_rejected(): void
    {
        $this->assertNull($this->steps(str_repeat('5', 19)));
    }

    public function test_a_crash_does_not_count(): void
    {
        // Steering hard left ('2' = left + throttle) drives the car off the one-cell road.
        $this->assertNull($this->steps(str_repeat('2', 18)));
    }

    public function test_a_lap_driven_with_the_browser_physics_passes_on_the_hard_preset(): void
    {
        // Keys driven with public/js/race-physics.js by a scripted driver (a beam search that keeps
        // the 300 cars closest to the finish each step) on Průsmyk: 585 steps to the finish.
        $preset = (require database_path('data/tracks/presets.php'))['hard'];
        $grid = TrackGrid::fromText(file_get_contents(database_path('data/tracks/'.$preset['file'])));
        $inputs = trim(file_get_contents(base_path('tests/Fixtures/hard-lap.txt')));

        $steps = LapCheck::steps($grid, $preset['start_x'], $preset['start_y'], $preset['start_angle'], $inputs, config('neuro'));

        $this->assertSame(585, $steps);
    }

    #[DataProvider('brokenInputs')]
    public function test_broken_input_is_rejected(string $inputs): void
    {
        $this->assertNull($this->steps($inputs));
    }

    public static function brokenInputs(): array
    {
        return [
            'empty' => [''],
            'unknown key' => [str_repeat('5', 17).'9'],
            'not a digit' => [str_repeat('5', 17).'x'],
            'longer than max_steps' => [str_repeat('4', 1501)],
        ];
    }
}
