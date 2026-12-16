<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\User;
use Database\Seeders\PresetTrackSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeedAndAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_preset_seeder_creates_the_easy_track_once(): void
    {
        $this->seed(PresetTrackSeeder::class);
        $this->seed(PresetTrackSeeder::class);

        $tracks = Track::where('difficulty', 'easy')->get();
        $this->assertCount(1, $tracks);

        $track = $tracks->first();
        $this->assertTrue($track->isPreset());
        $this->assertTrue($track->is_public);
        $this->assertSame(160 * 100, strlen($track->cells));
        $this->assertSame([], $track->grid()->validate($track->start_x, $track->start_y));
    }

    public function test_monza_is_a_single_public_preset_with_a_full_length_route(): void
    {
        $this->seed(PresetTrackSeeder::class);
        $this->seed(PresetTrackSeeder::class);

        $tracks = Track::where('difficulty', 'monza')->get();
        $this->assertCount(1, $tracks);
        $track = $tracks->sole();
        $this->assertTrue($track->is_public);
        $this->assertSame([160, 100], [$track->width, $track->height]);
        $this->assertSame([], $track->grid()->validate($track->start_x, $track->start_y));
        $this->assertGreaterThan(300, $track->grid()->distanceToFinish($track->start_x, $track->start_y));
        $this->get(route('tracks.show', $track))->assertOk()->assertSee('Monza')->assertSee('Žebříček trati');
    }

    public function test_each_preset_has_its_own_landscape_and_user_tracks_get_the_hillside(): void
    {
        $this->seed(PresetTrackSeeder::class);

        $themes = Track::whereNotNull('difficulty')->get()->mapWithKeys(fn (Track $track) => [$track->name => $track->forCanvas()['theme']]);
        $this->assertSame(['Lehká' => 'alpine', 'Kaňon' => 'canyon', 'Průsmyk' => 'snow', 'Monza' => 'tuscany'], $themes->all());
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
