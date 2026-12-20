<?php

namespace Tests\Feature;

use App\Campaign\Plan;
use App\Jobs\TrainCampaignJob;
use App\Models\Campaign;
use App\Models\SavedBrain;
use App\Models\Track;
use App\Models\User;
use App\Services\CampaignService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SavedBrainTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    private User $otherPlayer;

    private array $pool;

    private Track $exam;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->player = User::factory()->create();
        $this->otherPlayer = User::factory()->create();
        $this->pool = array_map(
            fn (int $length) => $this->makeTrack("Koridor {$length}", $length),
            [36, 40, 44, 24, 28],
        );
        $this->exam = $this->makeTrack('Zkouška', 32, exam: true);
    }

    private function makeTrack(string $name, int $length, ?User $owner = null, bool $exam = false): Track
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
        ]);
        $track->user()->associate($owner);
        $track->save();

        return $track;
    }

    private function plan(array $changes = []): Plan
    {
        $tracks = [$this->pool[0], $this->pool[1], $this->pool[2]];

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

    // ---- Test 1: Owner saves a finished campaign via POST route ----
    public function test_owner_saves_a_finished_campaign_via_post_route(): void
    {
        $campaign = $this->trained();
        $response = $this->actingAs($this->player)->postJson("/kampan/{$campaign->id}/mozek");

        $response->assertStatus(201);
        $response->assertJsonStructure(['id', 'name', 'start']);
        $this->assertStringContainsString('saved:', $response->json('start'));

        $brain = SavedBrain::first();
        $this->assertSame($this->player->id, $brain->user_id);
        $this->assertSame($campaign->id, $brain->campaign_id);
        $this->assertSame(Plan::HIDDEN, $brain->hidden_size);

        $finalGeneration = $campaign->run->generations()
            ->where('number', Plan::GENERATIONS)
            ->first();
        $expectedGenome = $finalGeneration->genomes[$campaign->exam['cars'][0]['index']];
        $this->assertEquals($expectedGenome, $brain->genome);
    }

    // ---- Test 2: Saving the same campaign twice returns the same brain ----
    public function test_saving_the_same_campaign_twice_returns_the_same_brain(): void
    {
        $campaign = $this->trained();

        $first = $this->actingAs($this->player)->postJson("/kampan/{$campaign->id}/mozek");
        $second = $this->actingAs($this->player)->postJson("/kampan/{$campaign->id}/mozek");

        $this->assertEquals(1, SavedBrain::count());
        $this->assertSame($first->json('id'), $second->json('id'));
    }

    // ---- Test 3: Another user gets 403 on save, and 403 on DELETE of the owner's brain ----
    public function test_the_database_refuses_a_second_copy_of_the_same_campaign(): void
    {
        $campaign = $this->trained();
        $this->actingAs($this->player)->postJson("/kampan/{$campaign->id}/mozek")->assertCreated();

        $copy = new SavedBrain(['name' => 'Kopie', 'hidden_size' => Plan::HIDDEN, 'genome' => [0.1]]);
        $copy->user()->associate($this->player);
        $copy->campaign()->associate($campaign);

        $this->expectException(UniqueConstraintViolationException::class);
        $copy->save();
    }

    public function test_another_user_gets_403_on_save_and_delete(): void
    {
        $campaign = $this->trained();

        // Save the brain first so it exists for the delete test
        $this->actingAs($this->player)->postJson("/kampan/{$campaign->id}/mozek");
        $brain = SavedBrain::first();

        // Other user gets 403 on save
        $response = $this->actingAs($this->otherPlayer)->postJson("/kampan/{$campaign->id}/mozek");
        $response->assertForbidden();

        // Other user gets 403 on delete of owner's brain
        $response = $this->actingAs($this->otherPlayer)->delete("/mozky/{$brain->id}");
        $response->assertForbidden();
    }

    // ---- Test 4: Saving a campaign still in training returns 422 ----
    public function test_saving_a_campaign_still_in_training_returns_422(): void
    {
        $campaign = $this->start();

        $response = $this->actingAs($this->player)->postJson("/kampan/{$campaign->id}/mozek");
        $response->assertStatus(422);
    }

    // ---- Test 5: Limit - with 3 brains already saved, saving another returns 422 ----
    public function test_limit_three_brains_already_saved_returns_422(): void
    {
        for ($i = 0; $i < SavedBrain::LIMIT; $i++) {
            $b = new SavedBrain([
                'name' => "Brain {$i}",
                'hidden_size' => Plan::HIDDEN,
                'genome' => [],
            ]);
            $b->user()->associate($this->player);
            $b->save();
        }

        $campaign = $this->trained();

        $response = $this->actingAs($this->player)->postJson("/kampan/{$campaign->id}/mozek");
        $response->assertStatus(422);
    }

    // ---- Test 6: Starting a campaign with start "saved:<id>" of an own brain ----
    public function test_starting_campaign_with_saved_brain_starter(): void
    {
        $trained = $this->trained();

        // Save the brain first
        $this->actingAs($this->player)->postJson("/kampan/{$trained->id}/mozek");
        $brain = SavedBrain::first();

        $savedKey = SavedBrain::startKey($brain->id);

        $newPlan = Plan::fromArray([
            'start' => $savedKey,
            'method' => 'genetic',
            'curve' => 'decay',
            'phases' => [
                ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 280],
                ['track_id' => $this->pool[1]->id, 'generations' => 58, 'cars' => 10],
                ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 10],
            ],
        ]);

        $newCampaign = $this->service()->start($this->player, $newPlan);
        $newCampaign->run->update(['seed' => 7]);

        (new TrainCampaignJob($newCampaign->id))->handle($this->service());
        $newCampaign = $newCampaign->refresh();

        $generation1 = $newCampaign->run->generations()->where('number', 1)->first();
        $this->assertEquals($brain->genome, $generation1->genomes[0]);
        $this->assertEquals('saved:'.$brain->id, $newCampaign->run->starter);
    }

    // ---- Test 7: Starting with another user's brain id, or a nonexistent id, returns 422 ----
    public function test_starting_with_another_users_brain_or_nonexistent_id_returns_422(): void
    {
        // Create a trained campaign for the other player and save their brain directly
        $otherTrained = $this->service()->start($this->otherPlayer, $this->plan());
        $otherTrained = (new TrainCampaignJob($otherTrained->id))->handle($this->service());

        // Save the other player's brain using the model directly
        $brainO = new SavedBrain([
            'name' => 'Cizí mozek',
            'hidden_size' => Plan::HIDDEN,
            'genome' => [],
        ]);
        $brainO->user()->associate($this->otherPlayer);
        $brainO->save();

        $otherBrain = SavedBrain::where('user_id', $this->otherPlayer->id)->first();

        // Test 1: starting with another user's brain id returns 422
        $newPlan = Plan::fromArray([
            'start' => SavedBrain::startKey($otherBrain->id),
            'method' => 'genetic',
            'curve' => 'decay',
            'phases' => [
                ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 280],
                ['track_id' => $this->pool[1]->id, 'generations' => 58, 'cars' => 10],
                ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 10],
            ],
        ]);

        $response = $this->actingAs($this->player)->postJson('/kampan', [
            'start' => 'saved:'.$otherBrain->id,
            'method' => 'genetic',
            'curve' => 'decay',
            'phases' => [
                ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 280],
                ['track_id' => $this->pool[1]->id, 'generations' => 58, 'cars' => 10],
                ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 10],
            ],
        ]);

        $response->assertStatus(422);

        // Test 2: starting with a nonexistent brain id returns 422
        $response2 = $this->actingAs($this->player)->postJson('/kampan', [
            'start' => 'saved:999999',
            'method' => 'genetic',
            'curve' => 'decay',
            'phases' => [
                ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 280],
                ['track_id' => $this->pool[1]->id, 'generations' => 58, 'cars' => 10],
                ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 10],
            ],
        ]);

        $response2->assertStatus(422);
    }

    public function test_a_start_value_with_a_trailing_newline_is_not_a_saved_brain(): void
    {
        // PHP's `$` also matches before a final newline; "saved:1\n" would pass the plan check
        // but never equal the canonical key the delete guard looks for.
        $this->assertNull(SavedBrain::idFromStart("saved:1\n"));
        $this->assertSame(1, SavedBrain::idFromStart('saved:1'));
    }

    // ---- Test 8: Owner deletes a brain - 204 and row gone ----
    public function test_owner_deletes_a_brain(): void
    {
        $campaign = $this->trained();

        // Save the brain first
        $this->actingAs($this->player)->postJson("/kampan/{$campaign->id}/mozek");
        $brain = SavedBrain::first();

        $response = $this->delete("/mozky/{$brain->id}");
        $response->assertNoContent();
        $response->assertStatus(204);

        $this->assertFalse(SavedBrain::exists());
    }

    // ---- Test 9: Deleting a brain a training campaign starts from returns 422 ----
    public function test_deleting_a_brain_a_training_campaign_starts_from_returns_422(): void
    {
        $trained = $this->trained();

        // Save the brain first
        $this->actingAs($this->player)->postJson("/kampan/{$trained->id}/mozek");
        $brain = SavedBrain::first();

        // Start a new campaign from this brain
        $savedKey = SavedBrain::startKey($brain->id);
        $newPlan = Plan::fromArray([
            'start' => (string) $savedKey,
            'method' => 'genetic',
            'curve' => 'decay',
            'phases' => [
                ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 280],
                ['track_id' => $this->pool[1]->id, 'generations' => 58, 'cars' => 10],
                ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 10],
            ],
        ]);

        $startingCampaign = $this->service()->start($this->player, $newPlan);
        $startingCampaign->run->update(['seed' => 7]);

        $response = $this->json('DELETE', "/mozky/{$brain->id}");
        $response->assertStatus(422);
    }

    // ---- Test 10: GET /kampan page view data contains 'saved' list with the brain and 'savedLimit' 3 ----
    public function test_get_kampan_page_view_data_contains_saved_list_and_saved_limit(): void
    {
        // First, save a brain from a trained campaign
        $campaign = $this->trained();
        $this->actingAs($this->player)->postJson("/kampan/{$campaign->id}/mozek");

        $response = $this->actingAs($this->player)->get('/kampan');

        $response->assertOk();
        $data = $response->viewData('data');

        $this->assertArrayHasKey('saved', $data);
        $this->assertArrayHasKey('savedLimit', $data);
        $this->assertSame(SavedBrain::LIMIT, $data['savedLimit']);

        // The saved list should contain the brain we just saved
        $this->assertCount(1, $data['saved']);
        $this->assertSame(SavedBrain::LIMIT, $data['savedLimit']);
    }
}
