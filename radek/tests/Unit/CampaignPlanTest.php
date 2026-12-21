<?php

namespace Tests\Unit;

use App\Campaign\Plan;
use InvalidArgumentException;
use OutOfRangeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The plan of a campaign: the budget rules, the numbering of generations and the learning curves. */
class CampaignPlanTest extends TestCase
{
    private static function data(array $changes = []): array
    {
        return $changes + [
            'start' => 'scratch',
            'method' => 'genetic',
            'curve' => 'constant',
            'style' => 'distance_time',
            'phases' => [
                ['track_id' => 1, 'generations' => 20, 'cars' => 100],
                ['track_id' => 4, 'generations' => 30, 'cars' => 150],
                ['track_id' => 7, 'generations' => 10, 'cars' => 50],
            ],
        ];
    }

    public function test_a_valid_plan_survives_a_round_trip(): void
    {
        $plan = Plan::fromArray(self::data(['start' => 'brain_2', 'method' => 'policy_gradient', 'curve' => 'decay']));

        $this->assertSame(self::data(['start' => 'brain_2', 'method' => 'policy_gradient', 'curve' => 'decay']), $plan->toArray());
        $this->assertEquals($plan, Plan::fromArray($plan->toArray()));
        $this->assertSame('brain_2', $plan->start());
        $this->assertSame('policy_gradient', $plan->method());
        $this->assertSame('decay', $plan->curve());
        $this->assertSame('distance_time', $plan->style());
        $this->assertSame([1, 4, 7], $plan->trackIds());
    }

    public function test_an_unknown_style_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Plan::fromArray(self::data(['style' => 'reckless']));
    }

    public function test_a_plan_stored_before_styles_existed_drives_balanced(): void
    {
        $old = self::data();
        unset($old['style']);

        $this->assertSame('distance_time', Plan::fromArray($old)->style());
    }

    public function test_the_whole_budget_may_go_to_one_track(): void
    {
        $plan = Plan::fromArray(self::data(['phases' => [['track_id' => 3, 'generations' => 60, 'cars' => 300]]]));

        $this->assertSame([['number' => 1, 'track_id' => 3, 'generations' => 60, 'cars' => 300, 'first' => 1, 'last' => 60]], $plan->phases());
    }

    public function test_generations_are_numbered_across_the_phases(): void
    {
        $phases = Plan::fromArray(self::data())->phases();

        $this->assertSame([1, 2, 3], array_column($phases, 'number'));
        $this->assertSame([1, 21, 51], array_column($phases, 'first'));
        $this->assertSame([20, 50, 60], array_column($phases, 'last'));
        $this->assertSame([100, 150, 50], array_column($phases, 'cars'));
    }

    public function test_a_generation_knows_its_phase(): void
    {
        $plan = Plan::fromArray(self::data());

        $this->assertSame([1, 1, 2, 2, 3, 3], array_map(fn (int $n) => $plan->phaseOf($n)['number'], [1, 20, 21, 50, 51, 60]));
        $this->assertSame(4, $plan->phaseOf(35)['track_id']);
    }

    #[DataProvider('outsideTheCampaign')]
    public function test_a_generation_outside_the_campaign_has_no_phase(int $generation): void
    {
        $this->expectException(OutOfRangeException::class);

        Plan::fromArray(self::data())->phaseOf($generation);
    }

    public static function outsideTheCampaign(): array
    {
        return [[0], [61], [-3]];
    }

    public function test_the_timeline_shows_the_start_middle_and_end_of_every_phase(): void
    {
        $this->assertSame([
            ['number' => 1, 'track_id' => 1, 'start' => 1, 'middle' => 10, 'end' => 20],
            ['number' => 2, 'track_id' => 4, 'start' => 21, 'middle' => 35, 'end' => 50],
            ['number' => 3, 'track_id' => 7, 'start' => 51, 'middle' => 55, 'end' => 60],
        ], Plan::fromArray(self::data())->timeline());
    }

    public function test_a_phase_of_one_generation_has_one_moment(): void
    {
        $plan = Plan::fromArray(self::data(['phases' => [
            ['track_id' => 1, 'generations' => 1, 'cars' => 10],
            ['track_id' => 2, 'generations' => 59, 'cars' => 290],
        ]]));

        $this->assertSame(['number' => 1, 'track_id' => 1, 'start' => 1, 'middle' => 1, 'end' => 1], $plan->timeline()[0]);
    }

    #[DataProvider('brokenPlans')]
    public function test_a_plan_that_breaks_a_rule_is_refused(array $changes): void
    {
        $this->expectException(InvalidArgumentException::class);

        Plan::fromArray(self::data($changes));
    }

    public static function brokenPlans(): array
    {
        $phase = fn (array $changes = []) => $changes + ['track_id' => 1, 'generations' => 60, 'cars' => 300];

        return [
            'unknown start' => [['start' => 'brain_4']],
            'unknown method' => [['method' => 'backprop']],
            'unknown curve' => [['curve' => 'cosine']],
            'no start' => [['start' => null]],
            'phases not a list' => [['phases' => 'all']],
            'phases with keys' => [['phases' => ['a' => $phase()]]],
            'no phases' => [['phases' => []]],
            'a phase that is not an array' => [['phases' => [7]]],
            'four tracks' => [['phases' => [
                ['track_id' => 1, 'generations' => 15, 'cars' => 75],
                ['track_id' => 2, 'generations' => 15, 'cars' => 75],
                ['track_id' => 3, 'generations' => 15, 'cars' => 75],
                ['track_id' => 4, 'generations' => 15, 'cars' => 75],
            ]]],
            'track id as a string' => [['phases' => [$phase(['track_id' => '1'])]]],
            'generations as a float' => [['phases' => [$phase(['generations' => 60.0])]]],
            'cars missing' => [['phases' => [['track_id' => 1, 'generations' => 60]]]],
            'track id zero' => [['phases' => [$phase(['track_id' => 0])]]],
            'the same track twice' => [['phases' => [
                ['track_id' => 1, 'generations' => 30, 'cars' => 150],
                ['track_id' => 1, 'generations' => 30, 'cars' => 150],
            ]]],
            'a phase without generations' => [['phases' => [
                ['track_id' => 1, 'generations' => 0, 'cars' => 150],
                ['track_id' => 2, 'generations' => 60, 'cars' => 150],
            ]]],
            'a phase with too few cars' => [['phases' => [
                ['track_id' => 1, 'generations' => 30, 'cars' => 9],
                ['track_id' => 2, 'generations' => 30, 'cars' => 291],
            ]]],
            'generations under the budget' => [['phases' => [$phase(['generations' => 59])]]],
            'generations over the budget' => [['phases' => [$phase(['generations' => 61])]]],
            'cars under the budget' => [['phases' => [$phase(['cars' => 299])]]],
            'cars over the budget' => [['phases' => [$phase(['cars' => 301])]]],
        ];
    }

    #[DataProvider('curves')]
    public function test_every_curve_names_a_strength_for_each_generation(string $curve): void
    {
        $schedule = Plan::fromArray(self::data(['curve' => $curve]))->schedule();

        $this->assertCount(Plan::GENERATIONS, $schedule);
        $this->assertTrue(array_is_list($schedule));
        foreach ($schedule as $strength) {
            $this->assertIsFloat($strength);
            $this->assertGreaterThan(0.0, $strength);
            $this->assertLessThanOrEqual(0.6, $strength);
        }
    }

    public static function curves(): array
    {
        return array_map(fn (string $curve) => [$curve], Plan::CURVES);
    }

    public function test_the_constant_curve_never_changes(): void
    {
        $this->assertSame(array_fill(0, 60, 0.5), Plan::fromArray(self::data())->schedule());
    }

    public function test_the_decay_curve_falls_by_four_percent_a_generation(): void
    {
        $schedule = Plan::fromArray(self::data(['curve' => 'decay']))->schedule();

        $this->assertSame(0.5, $schedule[0]);
        $this->assertSame(0.48, $schedule[1]);
        $this->assertSame(round(0.5 * 0.96 ** 59, 6), $schedule[59]);
    }

    public function test_the_restart_curve_jumps_back_up_at_every_track_and_every_fifteen_generations(): void
    {
        $schedule = Plan::fromArray(self::data(['curve' => 'restarts']))->schedule();

        // Phases 1-20, 21-50, 51-60: restarts at 1, 16, then 21, 36, then 51.
        $peaks = array_keys($schedule, 0.6, true);
        $this->assertSame([1, 16, 21, 36, 51], array_map(fn (int $index) => $index + 1, $peaks));
        $this->assertSame(round(0.6 * 0.87 ** 14, 6), $schedule[14]);
        $this->assertSame(round(0.6 * 0.87 ** 4, 6), $schedule[19]);
        $this->assertSame(round(0.6 * 0.87 ** 9, 6), $schedule[59]);
    }
}
