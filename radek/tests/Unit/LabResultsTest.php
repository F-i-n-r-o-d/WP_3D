<?php

namespace Tests\Unit;

use App\Support\LabResults;
use Tests\TestCase;

/** The lab reads what tools/compare-settings.php measured and matches a result to each choice. */
class LabResultsTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->file = tempnam(sys_get_temp_dir(), 'lab-results-');
        file_put_contents($this->file, json_encode([
            'seeds' => 10, 'cars' => 100, 'epochs_per_track' => 30,
            'variants' => [
                'baseline' => ['score' => 60.0, 'min' => 50.0, 'max' => 80.0, 'changes' => []],
                'relu' => ['score' => 55.5, 'min' => 40.0, 'max' => 70.0, 'changes' => ['activation' => 'relu']],
                'no_elites' => ['score' => 30.0, 'min' => 20.0, 'max' => 40.0, 'changes' => ['elite_count' => 0]],
                'decay_97' => ['score' => 62.0, 'min' => 55.0, 'max' => 70.0, 'changes' => ['mutation_decay' => 0.97]],
            ],
        ]));
    }

    protected function tearDown(): void
    {
        unlink($this->file);

        parent::tearDown();
    }

    public function test_a_choice_gets_the_variant_that_changed_exactly_it(): void
    {
        $results = new LabResults($this->file);

        $this->assertEquals(55.5, $results->for('activation', 'relu')['score']);
        $this->assertEquals(30.0, $results->for('elite_count', 0)['score']);
        // The form sends numbers as text.
        $this->assertEquals(62.0, $results->for('mutation_decay', '0.97')['score']);
    }

    public function test_the_default_value_of_a_setting_gets_the_baseline(): void
    {
        $results = new LabResults($this->file);

        $this->assertEquals(60.0, $results->baseline()['score']);
        $this->assertEquals(60.0, $results->for('activation', 'tanh')['score']);
        $this->assertEquals(60.0, $results->for('elite_count', 2)['score']);
    }

    public function test_a_value_that_was_not_measured_has_no_result(): void
    {
        $results = new LabResults($this->file);

        $this->assertNull($results->for('activation', 'silu'));
        $this->assertNull($results->for('elite_count', 5));
    }

    public function test_values_that_only_look_alike_do_not_match(): void
    {
        $results = new LabResults($this->file);

        // In PHP 0 == null and "relu" == true, but they are not the same setting.
        $this->assertNull($results->for('elite_count', null));
        $this->assertNull($results->for('activation', true));
        // The model has no default mutation rate, so 0 is not "the default".
        $this->assertNull($results->for('mutation_rate', 0));
    }

    public function test_without_the_file_nothing_is_measured(): void
    {
        $results = new LabResults($this->file.'-missing');

        $this->assertNull($results->baseline());
        $this->assertNull($results->for('activation', 'tanh'));
        $this->assertSame([], $results->setup);
    }

    public function test_the_setup_of_the_experiment_is_kept_apart_from_the_variants(): void
    {
        $this->assertSame(['seeds' => 10, 'cars' => 100, 'epochs_per_track' => 30], (new LabResults($this->file))->setup);
    }

    public function test_points_are_printed_with_a_decimal_comma(): void
    {
        $this->assertSame('67,2', LabResults::points(67.2));
    }

    public function test_only_a_difference_bigger_than_chance_gets_a_verdict(): void
    {
        file_put_contents($this->file, json_encode(['variants' => [
            'baseline' => ['changes' => [], 'scores' => [60, 62, 58, 61, 59]],
            // Every seed about 10 points higher: d = 10, 9, 11, 11, 9, mean 10, error 0.45.
            'better' => ['changes' => ['activation' => 'relu'], 'scores' => [70, 71, 69, 72, 68]],
            'worse' => ['changes' => ['activation' => 'silu'], 'scores' => [40, 41, 39, 42, 38]],
            // d = 5, -5, 4, -4, 1: mean 0.2 but error 2.0, so chance.
            'noise' => ['changes' => ['activation' => 'sigmoid'], 'scores' => [65, 57, 62, 57, 60]],
            // d = 0, 0, 1, 1, 3: mean 1.0, error 0.55 (sample variance, n - 1), so chance;
            // dividing by n would give error 0.49 and a false 'better'.
            'edge' => ['changes' => ['optimizer' => 'strategy'], 'scores' => [60, 62, 59, 62, 62]],
            'fewer_seeds' => ['changes' => ['elite_count' => 0], 'scores' => [90, 90, 90]],
        ]]));
        $results = new LabResults($this->file);

        $this->assertSame('better', $results->verdict($results->for('activation', 'relu')));
        $this->assertSame('worse', $results->verdict($results->for('activation', 'silu')));
        $this->assertNull($results->verdict($results->for('activation', 'sigmoid')));
        $this->assertNull($results->verdict($results->baseline()));
        $this->assertNull($results->verdict($results->for('optimizer', 'strategy')));
        // Seeds that do not pair up cannot be compared seed by seed.
        $this->assertNull($results->verdict($results->for('elite_count', 0)));
    }
}
