<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->member = User::factory()->create();
    }

    private function fixture(): array
    {
        $track = $this->member->tracks()->create([
            'name' => 'Zkušební trať', 'width' => 10, 'height' => 1,
            'cells' => '#########F', 'start_x' => 0, 'start_y' => 0, 'start_angle' => 0,
        ]);
        $run = $this->member->trainingRuns()->create([
            'track_id' => $track->id, 'population_size' => 10, 'hidden_size' => 4,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.3, 'seed' => 1,
        ]);
        $run->generations()->create([
            'number' => 1, 'genomes' => [[0]], 'fitness' => [0], 'best_fitness' => 0,
            'avg_fitness' => 0, 'finished_count' => 0, 'best_time' => null,
        ]);

        return [$track, $run];
    }

    public function test_admin_console_and_mutations_reject_non_admins(): void
    {
        [$track, $run] = $this->fixture();

        $this->get(route('admin.users'))->assertRedirect(route('login'));
        $this->actingAs($this->member);
        foreach (['admin.users', 'admin.tracks', 'admin.runs'] as $name) {
            $this->get(route($name))->assertForbidden();
        }

        $this->patch(route('admin.users.role', $this->admin), ['is_admin' => false])->assertForbidden();
        $this->delete(route('admin.users.delete', $this->admin))->assertForbidden();
        $this->delete(route('admin.tracks.delete', $track))->assertForbidden();
        $this->delete(route('admin.runs.delete', $run))->assertForbidden();

        $missingId = 999999;
        $this->patch(route('admin.users.role', $missingId), ['is_admin' => true])->assertForbidden();
        $this->delete(route('admin.users.delete', $missingId))->assertForbidden();
        $this->delete(route('admin.tracks.delete', $missingId))->assertForbidden();
        $this->delete(route('admin.runs.delete', $missingId))->assertForbidden();

        $this->assertTrue($this->admin->fresh()->is_admin);
        $this->assertModelExists($track);
        $this->assertModelExists($run);
        $this->assertDatabaseCount('generations', 1);
    }

    public function test_admin_gets_not_found_for_missing_mutation_targets(): void
    {
        $missingId = 999999;

        $this->actingAs($this->admin);
        $this->patch(route('admin.users.role', $missingId), ['is_admin' => true])->assertNotFound();
        $this->delete(route('admin.users.delete', $missingId))->assertNotFound();
        $this->delete(route('admin.tracks.delete', $missingId))->assertNotFound();
        $this->delete(route('admin.runs.delete', $missingId))->assertNotFound();
    }

    public function test_revoked_admin_with_stale_acting_as_model_cannot_mutate_accounts_tracks_or_runs(): void
    {
        [$track, $run] = $this->fixture();
        $staleAdmin = $this->admin;

        User::whereKey($staleAdmin->id)->update(['is_admin' => false]);
        $this->assertTrue($staleAdmin->is_admin);
        $this->assertFalse($staleAdmin->fresh()->is_admin);

        $this->actingAs($staleAdmin)->patch(route('admin.users.role', $this->member), ['is_admin' => true])->assertForbidden();
        $this->actingAs($staleAdmin)->delete(route('admin.users.delete', $this->member))->assertForbidden();
        $this->actingAs($staleAdmin)->delete(route('admin.tracks.delete', $track))->assertForbidden();
        $this->actingAs($staleAdmin)->delete(route('admin.runs.delete', $run))->assertForbidden();

        $this->assertFalse($this->member->fresh()->is_admin);
        $this->assertModelExists($this->member);
        $this->assertModelExists($track);
        $this->assertModelExists($run);
        $this->assertDatabaseCount('generations', 1);
    }

    public function test_admin_can_grant_and_revoke_roles_but_cannot_change_own_role_or_delete_self(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users'))->assertOk()->assertSee($this->member->email);
        $target = route('admin.users.role', $this->member);
        $this->patchJson($target, ['is_admin' => 'invalid'])->assertUnprocessable();
        $this->patch($target, ['is_admin' => 1])->assertRedirect(route('admin.users'));
        $this->assertTrue($this->member->fresh()->is_admin);
        $this->patch($target, ['is_admin' => 0])->assertRedirect(route('admin.users'));
        $this->assertFalse($this->member->fresh()->is_admin);

        $this->patch(route('admin.users.role', $this->admin), ['is_admin' => 0])->assertForbidden();
        $this->delete(route('admin.users.delete', $this->admin))->assertForbidden();
        $this->assertTrue($this->admin->fresh()->is_admin);
    }

    public function test_admin_can_delete_a_run_and_a_track(): void
    {
        [$track, $run] = $this->fixture();
        $this->actingAs($this->admin)->get(route('admin.tracks'))->assertOk()
            ->assertSee($track->name)->assertSee('Soukromá');
        $this->get(route('admin.runs'))->assertOk()->assertSee($run->label());
        $this->delete(route('admin.runs.delete', $run))->assertRedirect(route('admin.runs'));
        $this->assertModelMissing($run);
        $this->assertDatabaseCount('generations', 0);
        $this->assertModelExists($track);

        [$secondTrack, $secondRun] = $this->fixture();
        $this->delete(route('admin.tracks.delete', $secondTrack))->assertRedirect(route('admin.tracks'));
        $this->assertModelMissing($secondTrack);
        $this->assertModelMissing($secondRun);
        $this->assertDatabaseCount('generations', 0);
    }

    public function test_circuits_cannot_be_deleted_even_by_an_admin(): void
    {
        $circuit = new Track([
            'name' => 'Silverstone', 'width' => 10, 'height' => 1, 'is_public' => true,
            'cells' => '#########F', 'start_x' => 0, 'start_y' => 0, 'start_angle' => 0,
        ]);
        $circuit->circuit = 'silverstone';
        $circuit->save();
        $run = $this->member->trainingRuns()->create([
            'track_id' => $circuit->id, 'population_size' => 10, 'hidden_size' => 4,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.3, 'seed' => 1,
        ]);

        $this->actingAs($this->admin)->get(route('admin.tracks'))->assertOk()
            ->assertSee('Silverstone')->assertDontSee(route('admin.tracks.delete', $circuit));
        $this->delete(route('admin.tracks.delete', $circuit))->assertForbidden();
        $this->delete(route('tracks.destroy', $circuit))->assertForbidden();

        $this->assertModelExists($circuit);
        $this->assertModelExists($run);
    }

    public function test_admin_can_delete_another_account_and_its_content(): void
    {
        [$track, $run] = $this->fixture();

        $this->actingAs($this->admin)->delete(route('admin.users.delete', $this->member))->assertRedirect(route('admin.users'));
        $this->assertModelMissing($this->member);
        $this->assertModelMissing($track);
        $this->assertModelMissing($run);
        $this->assertDatabaseCount('generations', 0);
    }
}
