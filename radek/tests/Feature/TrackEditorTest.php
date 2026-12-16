<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackEditorTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = User::factory()->create();
    }

    /** A 160 × 100 grid with a road on row 50 from x = 10 to 30 and the finish at its end. */
    private function cells(bool $withFinish = true, bool $connected = true): string
    {
        $grid = array_fill(0, 100, str_repeat('.', 160));
        $row = str_repeat('.', 10).str_repeat('#', 20).($withFinish ? 'FF' : '##').str_repeat('.', 128);
        if (! $connected) {
            $row[25] = '.'; // a gap of grass between start and finish
        }
        $grid[50] = $row;

        return implode('', $grid);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Rovinka', 'is_public' => '1', 'cells' => $this->cells(),
            'start_x' => 12, 'start_y' => 50, 'start_angle' => 0,
        ];
    }

    private function trackOf(?User $owner, ?string $difficulty = null): Track
    {
        $track = new Track($this->payload() + ['width' => 160, 'height' => 100]);
        $track->difficulty = $difficulty;
        $track->user()->associate($owner);
        $track->save();

        return $track;
    }

    public function test_editor_page_opens(): void
    {
        $this->actingAs($this->me)->get('/tracks/create')->assertOk()->assertSee('data-editor', false);
    }

    public function test_a_valid_track_is_saved_for_me(): void
    {
        $response = $this->actingAs($this->me)->post('/tracks', $this->payload());

        $track = Track::firstOrFail();
        $response->assertRedirect("/tracks/{$track->id}");
        $this->assertSame($this->me->id, $track->user_id);
        $this->assertTrue($track->is_public);
        $this->assertSame(160, $track->width);
        $this->assertNull($track->difficulty);
    }

    public function test_track_without_finish_is_refused_with_a_reason(): void
    {
        $this->actingAs($this->me)->post('/tracks', $this->payload(['cells' => $this->cells(withFinish: false)]))
            ->assertSessionHasErrors(['cells' => 'Na trati chybí cíl.']);
        $this->assertSame(0, Track::count());
    }

    public function test_track_where_the_finish_cannot_be_reached_is_refused(): void
    {
        $this->actingAs($this->me)->post('/tracks', $this->payload(['cells' => $this->cells(connected: false)]))
            ->assertSessionHasErrors(['cells' => 'Ze startu se nedá dojet do cíle.']);
    }

    public function test_start_on_grass_is_refused(): void
    {
        $this->actingAs($this->me)->post('/tracks', $this->payload(['start_y' => 10]))
            ->assertSessionHasErrors(['cells' => 'Start musí být na silnici.']);
    }

    public function test_grid_with_wrong_size_or_unknown_cells_is_refused(): void
    {
        $this->actingAs($this->me)->post('/tracks', $this->payload(['cells' => 'F#']))->assertSessionHasErrors('cells');
        $this->actingAs($this->me)->post('/tracks', $this->payload(['cells' => 'X'.substr($this->cells(), 1)]))->assertSessionHasErrors('cells');
        $this->actingAs($this->me)->post('/tracks', $this->payload(['start_x' => 160]))->assertSessionHasErrors('start_x');
        $this->assertSame(0, Track::count());
    }

    public function test_owner_edits_the_track(): void
    {
        $track = $this->trackOf($this->me);

        $this->actingAs($this->me)->get("/tracks/{$track->id}/edit")->assertOk();
        $this->actingAs($this->me)->put("/tracks/{$track->id}", $this->payload(['name' => 'Nová', 'is_public' => '0']))
            ->assertRedirect("/tracks/{$track->id}");

        $this->assertSame('Nová', $track->fresh()->name);
        $this->assertFalse($track->fresh()->is_public);
    }

    public function test_others_cannot_edit_or_delete_and_presets_are_admin_only(): void
    {
        $someone = $this->trackOf(User::factory()->create());
        $preset = $this->trackOf(null, 'easy');

        foreach ([$someone, $preset] as $track) {
            $this->actingAs($this->me)->get("/tracks/{$track->id}/edit")->assertForbidden();
            $this->actingAs($this->me)->put("/tracks/{$track->id}", $this->payload(['name' => 'Hack']))->assertForbidden();
            $this->actingAs($this->me)->delete("/tracks/{$track->id}")->assertForbidden();
        }
        $this->assertSame(2, Track::where('name', 'Rovinka')->count());

        $this->me->is_admin = true;
        $this->me->save();
        $this->actingAs($this->me)->put("/tracks/{$preset->id}", $this->payload(['name' => 'Lehká 2']))->assertRedirect();
        $this->assertSame('Lehká 2', $preset->fresh()->name);
        $this->assertSame('easy', $preset->fresh()->difficulty);
    }

    public function test_deleting_a_track_deletes_its_runs(): void
    {
        $track = $this->trackOf($this->me);
        $run = new TrainingRun(['track_id' => $track->id, 'population_size' => 10, 'hidden_size' => 4, 'mutation_rate' => 0.1, 'mutation_strength' => 0.5, 'seed' => 1]);
        $run->user()->associate($this->me);
        $run->save();

        $this->actingAs($this->me)->delete("/tracks/{$track->id}")->assertRedirect('/tracks');

        $this->assertSame(0, Track::count());
        $this->assertSame(0, TrainingRun::count());
    }

    public function test_editor_gets_the_drawing_back_after_a_failed_save(): void
    {
        $cells = $this->cells(withFinish: false);

        $this->actingAs($this->me)->from('/tracks/create')->post('/tracks', $this->payload(['cells' => $cells]));

        $this->actingAs($this->me)->get('/tracks/create')->assertSee($cells, false);
    }
}
