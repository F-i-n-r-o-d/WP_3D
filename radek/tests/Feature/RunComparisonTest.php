<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RunComparisonTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Track $track;

    private TrainingRun $run;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->track = $this->makeTrack($this->owner, 'Koridor');
        $this->run = $this->makeRun($this->owner, $this->track, 3);
        app(TrainingService::class)->train($this->run, 1);
    }

    private function makeTrack(User $user, string $name): Track
    {
        $track = new Track([
            'name' => $name, 'width' => 10, 'height' => 1, 'cells' => str_repeat('#', 9).'F',
            'start_x' => 0, 'start_y' => 0, 'start_angle' => 0.0,
        ]);
        $track->user()->associate($user);
        $track->save();

        return $track;
    }

    private function makeRun(?User $user, Track $track, int $seed): TrainingRun
    {
        $run = new TrainingRun([
            'track_id' => $track->id, 'population_size' => 6, 'hidden_size' => 4,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.3, 'seed' => $seed,
        ]);
        if ($user) {
            $run->user()->associate($user);
        }
        $run->save();

        return $run;
    }

    private function show(string|int|array $compare)
    {
        return $this->actingAs($this->owner)->get("/runs/{$this->run->id}?".http_build_query(['compare' => $compare]));
    }

    public function test_page_without_compare_has_no_comparison(): void
    {
        $response = $this->actingAs($this->owner)->get("/runs/{$this->run->id}");

        $response->assertOk();
        $this->assertNull($response->viewData('data')['comparison']);
    }

    public function test_own_run_on_the_same_track_is_exposed_as_generation_summaries(): void
    {
        $other = $this->makeRun($this->owner, $this->track, 4);
        app(TrainingService::class)->train($other, 3);

        $response = $this->show($other->id);

        $response->assertOk();
        $data = $response->viewData('data');
        $comparison = $data['comparison'];

        $this->assertSame($other->id, $comparison['id']);
        $this->assertSame(['id', 'generations'], array_keys($comparison));
        $this->assertCount(3, $comparison['generations']);
        $this->assertSame(
            $other->generations()->get(['number', 'best_fitness', 'avg_fitness'])->toArray(),
            $comparison['generations'],
        );
        foreach ($comparison['generations'] as $generation) {
            $this->assertSame(['number', 'best_fitness', 'avg_fitness'], array_keys($generation));
        }

        // The page still shows the viewed run's own generations, not the other one's.
        $this->assertCount(1, $data['generations']);
        $this->assertStringNotContainsString('genomes', $response->getContent());
    }

    public function test_comparing_with_a_run_that_has_no_generations_gives_an_empty_list(): void
    {
        $other = $this->makeRun($this->owner, $this->track, 4);

        $comparison = $this->show($other->id)->assertOk()->viewData('data')['comparison'];

        $this->assertSame(['id' => $other->id, 'generations' => []], $comparison);
    }

    public function test_run_of_another_user_on_the_same_track_is_404(): void
    {
        $other = $this->makeRun(User::factory()->create(), $this->track, 4);

        $this->show($other->id)->assertNotFound();
    }

    public function test_pretrained_run_without_an_owner_is_404(): void
    {
        $pretrained = $this->makeRun(null, $this->track, 4);

        $this->show($pretrained->id)->assertNotFound();
    }

    public function test_own_run_on_another_track_is_404(): void
    {
        $other = $this->makeRun($this->owner, $this->makeTrack($this->owner, 'Jiná'), 4);

        $this->show($other->id)->assertNotFound();
    }

    public function test_comparing_a_run_with_itself_is_404(): void
    {
        $this->show($this->run->id)->assertNotFound();
    }

    public function test_unknown_run_is_404(): void
    {
        $this->show(999999)->assertNotFound();
    }

    /** @return array<string, array{string|int|array}> */
    public static function malformedIds(): array
    {
        return [
            'text' => ['abc'],
            'decimal' => ['1.5'],
            'negative' => ['-1'],
            'zero' => ['0'],
            'trailing text' => ['2abc'],
            'array' => [['2']],
        ];
    }

    #[DataProvider('malformedIds')]
    public function test_malformed_compare_is_404(string|array $compare): void
    {
        $this->makeRun($this->owner, $this->track, 4);

        $this->show($compare)->assertNotFound();
    }
}
