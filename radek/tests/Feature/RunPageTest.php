<?php

namespace Tests\Feature;

use App\Jobs\TrainRunJob;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RunPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private TrainingRun $run;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $track = new Track([
            'name' => 'Koridor', 'width' => 10, 'height' => 1, 'cells' => str_repeat('#', 9).'F',
            'start_x' => 0, 'start_y' => 0, 'start_angle' => 0.0,
        ]);
        $track->user()->associate($this->owner);
        $track->save();

        $this->run = new TrainingRun([
            'track_id' => $track->id, 'population_size' => 6, 'hidden_size' => 4,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.3, 'seed' => 3,
        ]);
        $this->run->user()->associate($this->owner);
        $this->run->save();
    }

    public function test_owner_sees_the_run_page_with_its_generations(): void
    {
        app(TrainingService::class)->train($this->run, 2);

        $response = $this->actingAs($this->owner)->get("/runs/{$this->run->id}");

        $response->assertOk()->assertSee('Koridor')->assertSee('id="run-data"', false);
        $this->assertCount(2, $response->viewData('data')['generations']);
    }

    public function test_page_works_before_the_first_generation(): void
    {
        $this->actingAs($this->owner)->get("/runs/{$this->run->id}")->assertOk()->assertSee('Zatím žádná generace');
    }

    public function test_other_user_gets_403_and_guest_goes_to_login(): void
    {
        $this->actingAs(User::factory()->create())->get("/runs/{$this->run->id}")->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->get("/runs/{$this->run->id}")->assertRedirect('/login');
    }

    /** Queues the run's training job on the database queue, the way a "Trénuj" click does in production. */
    private function queueTraining(): void
    {
        config(['queue.default' => 'database']);
        TrainRunJob::dispatch($this->run->id);
        config(['queue.default' => 'sync']);
    }

    public function test_the_page_warns_when_no_worker_picks_the_job_up(): void
    {
        $this->run->target_generation = 3;
        $this->run->save();
        $this->queueTraining();
        // A worker polling every second would have taken the job long before this.
        $this->travel(21)->seconds();

        $response = $this->actingAs($this->owner)->get("/runs/{$this->run->id}");

        $response->assertOk()
            ->assertSee('Trénink neběží. Fronta se nezpracovává – spusť composer dev nebo php artisan queue:work.');
        $this->assertTrue($response->viewData('queueStalled'));
    }

    public function test_no_warning_right_after_the_job_is_queued(): void
    {
        $this->run->target_generation = 3;
        $this->run->save();
        $this->queueTraining();

        $this->actingAs($this->owner)->get("/runs/{$this->run->id}")
            ->assertOk()->assertDontSee('Trénink neběží');
    }

    public function test_no_warning_while_a_worker_has_the_job(): void
    {
        $this->run->target_generation = 3;
        $this->run->save();
        $this->queueTraining();
        // A taken job stays in the table while it runs, marked as reserved.
        DB::table('jobs')->update(['reserved_at' => now()->getTimestamp()]);
        $this->travel(21)->seconds();

        $this->actingAs($this->owner)->get("/runs/{$this->run->id}")
            ->assertOk()->assertDontSee('Trénink neběží');
    }

    public function test_no_warning_when_the_run_has_nothing_left_to_train(): void
    {
        app(TrainingService::class)->train($this->run, 1);
        $this->run->target_generation = 1;
        $this->run->save();
        $this->queueTraining();
        $this->travel(21)->seconds();

        $this->actingAs($this->owner)->get("/runs/{$this->run->id}")
            ->assertOk()->assertDontSee('Trénink neběží');
    }

    public function test_no_warning_when_the_worker_already_took_the_job(): void
    {
        $this->run->target_generation = 3;
        $this->run->save();
        $this->travel(21)->seconds();

        $this->actingAs($this->owner)->get("/runs/{$this->run->id}")
            ->assertOk()->assertDontSee('Trénink neběží');
    }
}
