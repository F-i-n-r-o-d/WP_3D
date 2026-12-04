<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
