<?php

namespace Tests\Feature;

use App\Campaign\Plan;
use App\Jobs\TrainCampaignJob;
use App\Models\Campaign;
use App\Models\Track;
use App\Models\User;
use App\Services\CampaignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The campaign JSON endpoints: starting a campaign, watching its training,
 * replaying a generation and watching the final test.
 */
class CampaignControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    /** @var list<Track> the tracks a plan may train on */
    private array $pool;

    private Track $exam;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->player = User::factory()->create();
        $this->pool = array_map(
            fn (int $length) => $this->makeTrack("Koridor {$length}", $length),
            [36, 40, 44, 24, 28],
        );
        $this->exam = $this->makeTrack('Zkouška', 32, exam: true);
    }

    /** A straight corridor: the car starts at its left end and the finish is the last cell. */
    private function makeTrack(string $name, int $length, ?User $owner = null, bool $exam = false, ?int $maxSteps = null): Track
    {
        $track = new Track([
            'name' => $name,
            'is_public' => $owner === null,
            'width' => $length,
            'height' => 1,
            'cells' => str_repeat('#', $length - 1).'F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
            'is_exam' => $exam,
            'max_steps' => $maxSteps,
        ]);
        $track->user()->associate($owner);
        $track->save();

        return $track;
    }

    /**
     * A plan that is cheap to train: the big population lives for one generation only.
     * Phases: generation 1 on the first track, 2 to 59 on the second, 60 on the third.
     */
    private function plan(array $changes = [], ?array $tracks = null): Plan
    {
        $tracks ??= [$this->pool[0], $this->pool[1], $this->pool[2]];

        return Plan::fromArray($changes + [
            'start' => 'scratch',
            'method' => 'genetic',
            'curve' => 'decay',
            'phases' => [
                ['track_id' => $tracks[0]->id, 'generations' => 1, 'cars' => 280],
                ['track_id' => $tracks[1]->id, 'generations' => 58, 'cars' => 10],
                ['track_id' => $tracks[2]->id, 'generations' => 1, 'cars' => 10],
            ],
        ]);
    }

    private function service(): CampaignService
    {
        return app(CampaignService::class);
    }

    /** Starts a campaign with a fixed seed, so its training and its test tracks are the same every time. */
    private function start(?Plan $plan = null, ?User $player = null): Campaign
    {
        $campaign = $this->service()->start($player ?? $this->player, $plan ?? $this->plan());
        $campaign->run->update(['seed' => 7]);

        return $campaign;
    }

    private function trained(?Plan $plan = null): Campaign
    {
        $campaign = $this->start($plan);
        (new TrainCampaignJob($campaign->id))->handle($this->service());

        return $campaign->refresh();
    }

    public function test_the_run_page_of_a_campaign_sends_the_player_to_the_campaign(): void
    {
        $campaign = $this->start();

        $this->actingAs($this->player)->get(route('runs.show', $campaign->run))
            ->assertRedirect(route('campaign.page'));
    }

    public function test_a_valid_plan_creates_a_campaign_and_returns_its_id(): void
    {
        $response = $this->actingAs($this->player)
            ->postJson('/kampan', $this->plan()->toArray())
            ->assertStatus(201)
            ->assertJsonStructure(['id']);

        $this->assertSame(1, Campaign::count());
        $this->assertSame(Campaign::first()->id, $response->json('id'));
    }

    public function test_a_plan_with_style_speed_creates_campaign_with_scoring_speed(): void
    {
        $plan = Plan::fromArray(['start' => 'scratch', 'method' => 'genetic', 'curve' => 'decay', 'style' => 'speed', 'phases' => [
            ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 280],
            ['track_id' => $this->pool[1]->id, 'generations' => 58, 'cars' => 10],
            ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 10],
        ]]);

        $campaign = $this->service()->start($this->player, $plan);

        $this->assertSame('speed', $campaign->run->scoring);
    }

    public function test_a_plan_without_style_defaults_to_distance_time(): void
    {
        $plan = Plan::fromArray(['start' => 'scratch', 'method' => 'genetic', 'curve' => 'decay', 'phases' => [
            ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 280],
            ['track_id' => $this->pool[1]->id, 'generations' => 58, 'cars' => 10],
            ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 10],
        ]]);

        $campaign = $this->service()->start($this->player, $plan);

        $this->assertSame('distance_time', $campaign->run->scoring);
    }

    public function test_the_page_gives_each_built_in_track_its_record(): void
    {
        config(['neuro.records' => ['Koridor 36' => 120]]);

        $this->actingAs($this->player)->get(route('campaign.page'))->assertOk()
            ->assertViewHas('data', fn (array $data) => $data['tracks'][$this->pool[0]->id]['record'] === 120
                && $data['tracks'][$this->pool[1]->id]['record'] === null);
    }

    public function test_a_bad_plan_is_rejected_with_an_error_on_plan(): void
    {
        $plan = [
            'start' => 'scratch',
            'method' => 'genetic',
            'curve' => 'decay',
            'phases' => [
                ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 100],
                ['track_id' => $this->pool[1]->id, 'generations' => 1, 'cars' => 100],
                ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 100],
            ],
        ];

        $this->actingAs($this->player)
            ->postJson('/kampan', $plan)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['plan']);

        $this->assertSame(0, Campaign::count());
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $campaign = $this->start();

        $this->get("/kampan/{$campaign->id}")->assertRedirect('/login');
    }

    public function test_another_user_gets_403_on_show_replay_and_exam(): void
    {
        $campaign = $this->start();
        $rival = User::factory()->create();

        $this->actingAs($rival)
            ->get("/kampan/{$campaign->id}")
            ->assertStatus(403);
        $this->actingAs($rival)
            ->get("/kampan/{$campaign->id}/generace/1")
            ->assertStatus(403);
        $this->actingAs($rival)
            ->get("/kampan/{$campaign->id}/test/{$this->pool[0]->id}")
            ->assertStatus(403);
    }

    public function test_show_while_training_returns_200_with_null_exam(): void
    {
        $campaign = $this->start();

        $response = $this->actingAs($this->player)
            ->get("/kampan/{$campaign->id}")
            ->assertStatus(200);

        $this->assertSame('training', $response->json('status'));
        $this->assertNull($response->json('exam'));
    }

    public function test_a_timeline_replay_returns_200_with_cars(): void
    {
        $campaign = $this->trained();

        $response = $this->actingAs($this->player)
            ->get("/kampan/{$campaign->id}/generace/30")
            ->assertStatus(200);

        $this->assertNotEmpty($response->json('cars'));
    }

    public function test_a_replay_outside_the_timeline_is_404(): void
    {
        $campaign = $this->trained();

        $this->actingAs($this->player)
            ->get("/kampan/{$campaign->id}/generace/3")
            ->assertStatus(404);
    }

    public function test_the_test_is_404_before_finish_and_has_three_cars_after(): void
    {
        $campaign = $this->start();

        $this->actingAs($this->player)
            ->get("/kampan/{$campaign->id}/test/{$this->pool[0]->id}")
            ->assertStatus(404);

        (new TrainCampaignJob($campaign->id))->handle($this->service());
        $campaign = $campaign->refresh();
        $this->assertTrue($campaign->isFinished());

        $this->actingAs($this->player)
            ->get("/kampan/{$campaign->id}/test/{$this->pool[0]->id}")
            ->assertStatus(200)
            ->assertJsonCount(CampaignService::TEST_CARS, 'cars');
    }

    public function test_an_exam_replay_of_a_track_that_was_not_tested_is_422(): void
    {
        $campaign = $this->trained();
        $other = $this->makeTrack('Jinde', 20, $this->player);

        $this->actingAs($this->player)
            ->getJson("/kampan/{$campaign->id}/test/{$other->id}")
            ->assertStatus(422);
    }

    public function test_the_test_replays_an_exam_track_that_has_no_page_of_its_own(): void
    {
        $campaign = $this->trained();
        $this->assertContains($this->exam->id, array_column($campaign->exam['tracks'], 'track_id'));

        $this->actingAs($this->player)
            ->get("/kampan/{$campaign->id}/test/{$this->exam->id}")
            ->assertStatus(200)
            ->assertJsonCount(CampaignService::TEST_CARS, 'cars');
    }
}
