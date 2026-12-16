<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use App\Support\LapTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RunPageBroadcastTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Track $track;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['name' => 'Tomáš']);
        $this->track = new Track([
            'name' => 'Koridor',
            'width' => 10,
            'height' => 1,
            'cells' => str_repeat('#', 9).'F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ]);
        $this->track->user()->associate($this->owner);
        $this->track->save();
    }

    private function makeRun(int $population = 6, int $seed = 3): TrainingRun
    {
        $run = new TrainingRun([
            'track_id' => $this->track->id,
            'population_size' => $population,
            'hidden_size' => 4,
            'mutation_rate' => 0.1,
            'mutation_strength' => 0.3,
            'seed' => $seed,
        ]);
        $run->user()->associate($this->owner);
        $run->save();

        return $run;
    }

    /** Two runs on the same track; with these seeds only the second one reaches the finish. */
    private function pairWithRecord(): array
    {
        $first = $this->makeRun(seed: 3);
        $second = $this->makeRun(seed: 11);
        app(TrainingService::class)->train($first, 4);
        app(TrainingService::class)->train($second, 4);

        return [$first, $second];
    }

    public function test_page_without_a_record_says_what_will_happen(): void
    {
        $run = $this->makeRun(population: 30);

        $response = $this->actingAs($this->owner)->get("/runs/{$run->id}")->assertOk();

        $response->assertSee('Dojede 30 neuronových aut do cíle trati Koridor?');
    }

    public function test_page_of_a_run_that_does_not_hold_the_record_says_it_will_beat_it(): void
    {
        [$first, $second] = $this->pairWithRecord();

        $response = $this->actingAs($this->owner)->get("/runs/{$first->id}")->assertOk();

        $response->assertSee('Porazí ');
        $response->assertSee('rekord trati Koridor?');
    }

    public function test_page_of_the_run_that_holds_the_record_says_it_keeps_it(): void
    {
        [$first, $second] = $this->pairWithRecord();

        $response = $this->actingAs($this->owner)->get("/runs/{$second->id}")->assertOk();

        $response->assertSee('Rekord trati Koridor');
        $response->assertSee('drží tento trénink');
    }

    public function test_run_data_json_block_has_chase_url_steps_per_second_and_run_id(): void
    {
        $run = $this->makeRun(population: 30);

        $response = $this->actingAs($this->owner)->get("/runs/{$run->id}")->assertOk();

        $this->assertStringContainsString('id="run-data"', $response->getContent());
        $data = $response->viewData('data');
        $this->assertSame(route('runs.chase', [$run, 'track' => $run->track_id]), $data['chaseUrl']);
        $this->assertSame(config('neuro.steps_per_second'), $data['stepsPerSecond']);
        $this->assertSame(30, $data['stepsPerSecond']);
        $this->assertSame($run->id, $data['runId']);
    }

    public function test_lap_time_format(): void
    {
        $this->assertSame('15,50 s', LapTime::format(465));
        $this->assertSame('–', LapTime::format(null));
        $this->assertSame('1,00 s', LapTime::format(30));
    }
}
