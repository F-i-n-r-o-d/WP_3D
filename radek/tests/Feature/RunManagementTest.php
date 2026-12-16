<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RunManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $other;

    private Track $track;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create();
        $this->other = User::factory()->create(['name' => 'Petra']);

        $this->track = new Track([
            'name' => 'Koridor', 'width' => 10, 'height' => 1, 'cells' => str_repeat('#', 9).'F',
            'start_x' => 0, 'start_y' => 0, 'start_angle' => 0.0,
        ]);
        $this->track->user()->associate($this->me);
        $this->track->save();
    }

    private function makeRun(User $user, array $overrides = []): TrainingRun
    {
        return $user->trainingRuns()->create($overrides + [
            'track_id' => $this->track->id, 'population_size' => 10, 'hidden_size' => 4,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.3, 'seed' => 1,
        ]);
    }

    public function test_index_shows_only_my_runs(): void
    {
        $mine = $this->makeRun($this->me, ['name' => 'Můj jarní test']);
        $theirs = $this->makeRun($this->other, ['name' => 'Petřin test']);

        $this->actingAs($this->me)->get('/runs')
            ->assertOk()
            ->assertSee('Moje tréninky')
            ->assertSee('Můj jarní test')
            ->assertSee($mine->track->name)
            ->assertSee(route('runs.show', $mine))
            ->assertDontSee('Petřin test');
    }

    public function test_a_campaign_s_run_stays_out_of_the_run_lists(): void
    {
        $mine = $this->makeRun($this->me, ['name' => 'Můj jarní test']);
        $campaignRun = $this->makeRun($this->me, ['name' => 'Kampaň']);
        $campaign = new Campaign(['plan' => ['start' => 'scratch']]);
        $campaign->user()->associate($this->me);
        $campaign->run()->associate($campaignRun);
        $campaign->save();

        $this->actingAs($this->me)->get('/runs')
            ->assertOk()
            ->assertSee(route('runs.show', $mine))
            ->assertDontSee(route('runs.show', $campaignRun));
        $this->assertSame([$mine->id], TrainingRun::outsideCampaigns()->pluck('id')->all());
    }

    public function test_index_prints_a_track_once_however_many_runs_use_it(): void
    {
        $this->makeRun($this->me);
        $this->makeRun($this->me);

        $html = $this->actingAs($this->me)->get('/runs')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-track-json="'.$this->track->id.'"'));
        $this->assertSame(2, substr_count($html, 'data-track-of="'.$this->track->id.'"'));
    }

    public function test_rename_works_and_an_empty_name_goes_back_to_the_default_label(): void
    {
        $run = $this->makeRun($this->me);

        $this->actingAs($this->me)
            ->patch(route('runs.update', $run), ['name' => '  Jarní test  '])
            ->assertRedirect(route('runs.show', $run))
            ->assertSessionHas('status', 'Trénink uložen.');
        $this->assertSame('Jarní test', $run->fresh()->name);
        $this->assertSame('Jarní test (Koridor)', $run->fresh()->label());

        $this->actingAs($this->me)
            ->patch(route('runs.update', $run), ['name' => '   '])
            ->assertRedirect(route('runs.show', $run));
        $this->assertNull($run->fresh()->name);
        $this->assertSame("Trénink #{$run->id} (Koridor)", $run->fresh()->label());
    }

    public function test_another_user_cannot_rename_or_delete_my_run(): void
    {
        $run = $this->makeRun($this->me);

        $this->actingAs($this->other)->patch(route('runs.update', $run), ['name' => 'Ukradeno'])->assertForbidden();
        $this->actingAs($this->other)->delete(route('runs.destroy', $run))->assertForbidden();

        $this->assertNull($run->fresh()->name);
        $this->assertSame($run->id, $run->fresh()->id);
    }

    public function test_owner_deletes_the_run_with_its_generations(): void
    {
        $run = $this->makeRun($this->me);
        $run->generations()->create([
            'number' => 1, 'genomes' => [[0]], 'fitness' => [0], 'best_fitness' => 0,
            'avg_fitness' => 0, 'finished_count' => 0, 'best_time' => null,
        ]);

        $this->actingAs($this->me)
            ->delete(route('runs.destroy', $run))
            ->assertRedirect(route('runs.index'))
            ->assertSessionHas('status', 'Trénink smazán.');

        $this->assertDatabaseMissing('training_runs', ['id' => $run->id]);
        $this->assertDatabaseCount('generations', 0);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $run = $this->makeRun($this->me);

        $this->get('/runs')->assertRedirect('/login');
        $this->patch(route('runs.update', $run), ['name' => 'Test'])->assertRedirect('/login');
        $this->delete(route('runs.destroy', $run))->assertRedirect('/login');
    }
}
