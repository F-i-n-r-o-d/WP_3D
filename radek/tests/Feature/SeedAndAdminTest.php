<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\User;
use Database\Seeders\CircuitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeedAndAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_circuit_seeder_creates_the_easy_starter_track_once(): void
    {
        $this->seed(CircuitSeeder::class);
        $this->seed(CircuitSeeder::class);

        $tracks = Track::where('difficulty', 'easy')->get();
        $this->assertCount(1, $tracks);

        $track = $tracks->first();
        $this->assertTrue($track->isPreset());
        $this->assertTrue($track->is_public);
        $this->assertSame('Red Bull Ring', $track->name);
        $this->assertSame('red-bull-ring', $track->circuit);
        $this->assertSame(267 * 174, strlen($track->cells));
        $this->assertSame([], $track->grid()->validate($track->start_x, $track->start_y));
    }

    public function test_monza_gp_is_a_single_public_medium_starter_with_a_full_length_route(): void
    {
        $this->seed(CircuitSeeder::class);
        $this->seed(CircuitSeeder::class);

        $tracks = Track::where('circuit', 'monza-gp')->get();
        $this->assertCount(1, $tracks);
        $track = $tracks->sole();
        $this->assertTrue($track->is_public);
        $this->assertSame('medium', $track->difficulty);
        $this->assertSame('Monza GP', $track->name);
        $this->assertSame([], $track->grid()->validate($track->start_x, $track->start_y));
        $this->assertGreaterThan(1000, $track->grid()->distanceToFinish($track->start_x, $track->start_y));
        $this->get(route('tracks.show', $track))->assertOk()->assertSee('Monza GP')->assertSee('Žebříček trati');
    }

    public function test_each_starter_circuit_has_its_landscape_and_user_tracks_get_the_hillside(): void
    {
        $this->seed(CircuitSeeder::class);

        $themes = Track::whereNotNull('difficulty')->get()->mapWithKeys(fn (Track $track) => [$track->name => $track->forCanvas()['theme']]);
        $this->assertSame([
            'Monako' => 'alpine',
            'Monza GP' => 'tuscany',
            'Red Bull Ring' => 'alpine',
            'Zandvoort' => 'alpine',
        ], $themes->all());
        $this->assertSame('alpine', (new Track)->theme());
    }

    public function test_make_admin_promotes_an_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'anna@example.com']);

        $this->artisan('make:admin', ['email' => 'anna@example.com'])->assertSuccessful();

        $this->assertTrue($user->fresh()->is_admin);
    }

    public function test_make_admin_fails_for_unknown_email(): void
    {
        $this->artisan('make:admin', ['email' => 'nobody@example.com'])->assertFailed();
    }
}
