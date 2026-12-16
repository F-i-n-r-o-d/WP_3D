<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackAndRunPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = User::factory()->create();
        $this->other = User::factory()->create(['name' => 'Petra']);
    }

    private function track(?User $owner, string $name, bool $public = false, ?string $difficulty = null): Track
    {
        $track = new Track([
            'name' => $name, 'is_public' => $public, 'width' => 10, 'height' => 1,
            'cells' => str_repeat('#', 9).'F', 'start_x' => 0, 'start_y' => 0, 'start_angle' => 0.0,
        ]);
        $track->difficulty = $difficulty;
        $track->user()->associate($owner);
        $track->save();

        return $track;
    }

    private function validRun(Track $track, array $overrides = []): array
    {
        return $overrides + [
            'track_id' => $track->id, 'population_size' => 20, 'hidden_size' => 6,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.5,
        ];
    }

    public function test_track_list_shows_presets_mine_and_others_public_but_not_others_private(): void
    {
        $this->track(null, 'Lehká', true, 'easy');
        $this->track($this->me, 'Moje okruh');
        $this->track($this->other, 'Petřina veřejná', true);
        $this->track($this->other, 'Petřina tajná');

        $this->actingAs($this->me)->get('/tracks')
            ->assertOk()
            ->assertSeeInOrder(['Lehká', 'Moje okruh', 'Petřina veřejná'])
            ->assertDontSee('Petřina tajná');
    }

    public function test_track_page_shows_only_my_runs(): void
    {
        $track = $this->track(null, 'Lehká', true, 'easy');
        foreach ([$this->me, $this->other] as $user) {
            $run = new TrainingRun($this->validRun($track) + ['seed' => 1]);
            $run->user()->associate($user);
            $run->save();
        }
        $mine = $this->me->trainingRuns()->first();
        $theirs = $this->other->trainingRuns()->first();

        $this->actingAs($this->me)->get("/tracks/{$track->id}")
            ->assertOk()
            ->assertSee("Trénink #{$mine->id}")
            ->assertDontSee("Trénink #{$theirs->id}");
    }

    public function test_private_track_of_someone_else_is_forbidden(): void
    {
        $secret = $this->track($this->other, 'Petřina tajná');

        $this->actingAs($this->me)->get("/tracks/{$secret->id}")->assertForbidden();
        $this->actingAs($this->me)->get("/runs/create?track={$secret->id}")->assertForbidden();
        // Same answer as for a track that does not exist, so private ids cannot be probed.
        $this->actingAs($this->me)->post('/runs', $this->validRun($secret))->assertSessionHasErrors('track_id');
        $this->assertSame(0, TrainingRun::count());
    }

    public function test_admin_sees_private_tracks(): void
    {
        $secret = $this->track($this->other, 'Petřina tajná');
        $this->me->is_admin = true;
        $this->me->save();

        $this->actingAs($this->me)->get("/tracks/{$secret->id}")->assertOk();
    }

    public function test_creating_a_run_saves_it_for_me_and_opens_it(): void
    {
        $track = $this->track(null, 'Lehká', true, 'easy');

        $response = $this->actingAs($this->me)->post('/runs', $this->validRun($track, ['seed' => 42]));

        $run = TrainingRun::firstOrFail();
        $response->assertRedirect("/runs/{$run->id}");
        $this->assertSame($this->me->id, $run->user_id);
        $this->assertSame(42, $run->seed);
    }

    public function test_run_without_seed_gets_a_random_one(): void
    {
        $track = $this->track(null, 'Lehká', true, 'easy');

        $this->actingAs($this->me)->post('/runs', $this->validRun($track));

        $this->assertNotNull(TrainingRun::firstOrFail()->seed);
    }

    public function test_run_parameters_are_validated(): void
    {
        $track = $this->track(null, 'Lehká', true, 'easy');

        $this->actingAs($this->me)
            ->post('/runs', $this->validRun($track, [
                'population_size' => 1001, 'hidden_size' => 3, 'mutation_rate' => 0.9, 'mutation_strength' => 0,
            ]))
            ->assertSessionHasErrors(['population_size', 'hidden_size', 'mutation_rate', 'mutation_strength']);
        $this->actingAs($this->me)->post('/runs', $this->validRun($track, ['track_id' => 999]))
            ->assertSessionHasErrors('track_id');
        $this->assertSame(0, TrainingRun::count());
    }

    public function test_user_id_cannot_be_injected(): void
    {
        $track = $this->track(null, 'Lehká', true, 'easy');

        $this->actingAs($this->me)->post('/runs', $this->validRun($track, ['user_id' => $this->other->id]));

        $this->assertSame($this->me->id, TrainingRun::firstOrFail()->user_id);
    }

    public function test_guest_can_browse_public_tracks_without_private_tracks_or_run_actions(): void
    {
        $public = $this->track($this->other, 'Veřejný okruh', true);
        $private = $this->track($this->other, 'Soukromý okruh');
        $this->track(null, 'Lehká', true, 'easy');
        $hiddenPreset = $this->track(null, 'Skrytá zkouška', false, 'hard');
        $this->get('/')->assertOk()->assertDontSee($hiddenPreset->name);
        $this->get("/tracks/{$hiddenPreset->id}")->assertForbidden();
        $run = $this->other->trainingRuns()->create($this->validRun($public) + ['seed' => 1]);

        $this->get('/tracks')->assertOk()
            ->assertSee('Lehká')->assertSee($public->name)->assertDontSee($private->name)
            ->assertDontSee('Nakreslit trať')->assertDontSee($hiddenPreset->name);
        $this->get("/tracks/{$public->id}")->assertOk()
            ->assertSee('Přihlásit se a trénovat')
            ->assertDontSee('Moje tréninky')
            ->assertDontSee(route('runs.show', $run));
        $this->get("/tracks/{$private->id}")->assertForbidden();
        $this->get('/tracks/create')->assertRedirect('/login');
        $this->get("/tracks/{$public->id}/edit")->assertRedirect('/login');
        $this->get("/runs/{$run->id}")->assertRedirect('/login');
        $this->post("/runs/{$run->id}/train", ['count' => 1])->assertRedirect('/login');
    }

    public function test_malformed_track_id_is_a_validation_error_not_a_crash(): void
    {
        $this->actingAs($this->me)->post('/runs', ['track_id' => [1]] + $this->validRun($this->track(null, 'Lehká', true, 'easy')))
            ->assertSessionHasErrors('track_id');
        $this->actingAs($this->me)->get('/runs/create?track[]=1')->assertSessionHasErrors('track');
        $this->actingAs($this->me)->get('/runs/create?track=999')->assertNotFound();
    }

    public function test_admin_can_start_a_run_on_a_private_track(): void
    {
        $secret = $this->track($this->other, 'Petřina tajná');
        $this->me->is_admin = true;
        $this->me->save();

        $this->actingAs($this->me)->post('/runs', $this->validRun($secret))->assertRedirect();
        $this->assertSame(1, TrainingRun::count());
    }

    public function test_hidden_preset_is_listed_only_for_the_admin(): void
    {
        $this->track(null, 'Skrytá', public: false, difficulty: 'easy');
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($this->me)->get(route('tracks.index'))->assertOk()->assertDontSee('Skrytá');
        $this->actingAs($admin)->get(route('tracks.index'))->assertOk()->assertSee('Skrytá');
    }

    public function test_track_list_shows_the_real_circuits_but_not_the_exam_circuit(): void
    {
        $this->track(null, 'Suzuka', public: true)->forceFill(['circuit' => 'suzuka'])->save();
        $this->track(null, 'Nordschleife', public: true)->forceFill(['circuit' => 'nordschleife', 'is_exam' => true])->save();

        $this->actingAs($this->me)->get(route('tracks.index'))->assertOk()
            ->assertSeeInOrder(['Skutečné okruhy', 'Suzuka', 'Tréninkové'])
            ->assertSee('5,8 km')
            ->assertDontSee('Nordschleife');
    }

    public function test_public_tracks_are_paged_by_24(): void
    {
        foreach (range(1, 25) as $n) {
            $this->track($this->other, sprintf('Veřejná %02d', $n), public: true);
        }

        $this->actingAs($this->me)->get(route('tracks.index'))
            ->assertSee('Veřejná 25')->assertDontSee('Veřejná 01')->assertSee('Starší ›');
        $this->actingAs($this->me)->get(route('tracks.index', ['verejne' => 2]))
            ->assertSee('Veřejná 01')->assertDontSee('Veřejná 25');
    }
}
