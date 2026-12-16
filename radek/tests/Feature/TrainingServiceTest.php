<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainingServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Track $track;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        // A 20 × 3 corridor with the finish at the right end.
        $road = str_repeat('#', 19).'F';
        $this->track = new Track([
            'name' => 'Koridor',
            'width' => 20,
            'height' => 3,
            'cells' => $road.$road.$road,
            'start_x' => 0,
            'start_y' => 1,
            'start_angle' => 0.0,
        ]);
        $this->track->user()->associate($this->user);
        $this->track->save();
    }

    private function makeRun(array $overrides = []): TrainingRun
    {
        $run = new TrainingRun($overrides + [
            'track_id' => $this->track->id,
            'population_size' => 8,
            'hidden_size' => 4,
            'mutation_rate' => 0.2,
            'mutation_strength' => 0.5,
            'seed' => 7,
        ]);
        $run->user()->associate($this->user);
        $run->save();

        return $run;
    }

    public function test_training_creates_numbered_generations_with_stats(): void
    {
        $run = $this->makeRun();

        $generations = app(TrainingService::class)->train($run, 3);

        $this->assertSame([1, 2, 3], array_map(fn ($g) => $g->number, $generations));
        foreach ($generations as $generation) {
            $this->assertCount(8, $generation->genomes);
            $this->assertCount(8, $generation->fitness);
            $this->assertSame(max($generation->fitness), $generation->best_fitness);
        }
    }

    public function test_training_again_continues_from_the_last_generation(): void
    {
        $run = $this->makeRun();
        $service = app(TrainingService::class);

        $service->train($run, 2);
        $more = $service->train($run->fresh(), 2);

        $this->assertSame([3, 4], array_map(fn ($g) => $g->number, $more));
        $this->assertSame(4, $run->generations()->count());
    }

    public function test_same_seed_gives_the_same_training(): void
    {
        $service = app(TrainingService::class);

        $a = $service->train($this->makeRun(), 3);
        $b = $service->train($this->makeRun(), 3);

        $this->assertSame($a[2]->genomes, $b[2]->genomes);
        $this->assertSame($a[2]->fitness, $b[2]->fitness);
    }

    public function test_transfer_starts_from_the_parent_best_car(): void
    {
        $service = app(TrainingService::class);
        $parent = $this->makeRun();
        $service->train($parent, 2);

        $child = $this->makeRun(['parent_run_id' => $parent->id, 'seed' => 99]);
        [$first] = $service->train($child, 1);

        $this->assertSame($parent->fresh()->latestGeneration->bestGenome(), $first->genomes[0]);
    }

    public function test_replay_returns_a_path_for_every_car(): void
    {
        $run = $this->makeRun();
        [$generation] = app(TrainingService::class)->train($run, 1);

        $cars = app(TrainingService::class)->replay($run, $generation)['cars'];

        $this->assertCount(8, $cars);
        $this->assertNotEmpty($cars[0]['path']);
        $this->assertSame($generation->fitness, array_column($cars, 'fitness'));
    }

    public function test_transfer_needs_the_same_hidden_size(): void
    {
        $service = app(TrainingService::class);
        $parent = $this->makeRun();
        $service->train($parent, 1);
        $child = $this->makeRun(['parent_run_id' => $parent->id, 'hidden_size' => 6]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('same hidden layer size');

        $service->train($child, 1);
    }

    public function test_training_with_stale_preloaded_latest_generation_appends_next_number(): void
    {
        $service = app(TrainingService::class);
        $run = $this->makeRun();
        $service->train($run, 1);

        $first = TrainingRun::findOrFail($run->id);
        $second = TrainingRun::with('latestGeneration')->findOrFail($run->id);

        $this->assertTrue($second->relationLoaded('latestGeneration'));
        $this->assertSame(1, $second->latestGeneration->number);

        [$secondGeneration] = $service->train($first, 1);
        [$thirdGeneration] = $service->train($second, 1);

        $this->assertSame(2, $secondGeneration->number);
        $this->assertSame(3, $thirdGeneration->number);
        $this->assertSame([1, 2, 3], $run->generations()->pluck('number')->all());
    }

    public function test_training_resumes_when_prior_generation_has_null_fitness(): void
    {
        $service = app(TrainingService::class);
        $expected = $service->train($this->makeRun(), 2);

        $run = $this->makeRun();
        [$first] = $service->train($run, 1);
        $first->update(['fitness' => null]);

        [$second] = $service->train($run->fresh(), 1);

        $this->assertSame(2, $second->number);
        $this->assertSame($expected[1]->genomes, $second->genomes);
        $this->assertSame($expected[1]->fitness, $second->fitness);
        $this->assertSame(2, $run->generations()->count());

        $preserved = $first->fresh();
        $this->assertNotNull($preserved);
        $this->assertSame(1, $preserved->number);
        $this->assertSame($first->genomes, $preserved->genomes);
        $this->assertSame($first->best_fitness, $preserved->best_fitness);
        $this->assertNull($preserved->fitness);
    }

    public function test_replay_follows_an_edited_track(): void
    {
        $run = $this->makeRun();
        $service = app(TrainingService::class);
        $service->train($run, 1);
        $generation = $run->generations()->first();
        $before = $service->replay($run, $generation);

        // Shorter corridor: the finish moves from column 19 to column 9.
        $road = str_repeat('#', 9).'F'.str_repeat('.', 10);
        $run->track->update(['cells' => $road.$road.$road]);

        $after = $service->replay($run->fresh(), $generation->fresh());

        $this->assertNotEquals(array_column($before['cars'], 'steps'), array_column($after['cars'], 'steps'));
        $this->assertSame($after, $service->replay($run->fresh(), $generation->fresh()));
    }
}
