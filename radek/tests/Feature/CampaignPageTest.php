<?php

namespace Tests\Feature;

use App\Campaign\Plan;
use App\Models\Campaign;
use App\Models\Track;
use App\Models\User;
use App\Services\CampaignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignPageTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    private CampaignService $service;

    private array $pool;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake(); // a started campaign stays in training until a test finishes it
        $this->player = User::factory()->create();
        $this->service = app(CampaignService::class);

        $this->pool = array_map(
            fn (int $length) => $this->makeTrack("Koridor {$length}", $length),
            [36, 40, 44, 24, 28],
        );
    }

    private function makeTrack(string $name, int $length, ?User $owner = null): Track
    {
        $track = new Track([
            'name' => $name,
            'is_public' => true,
            'width' => $length,
            'height' => 1,
            'cells' => str_repeat('#', $length - 1).'F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
            'is_exam' => false,
        ]);

        if ($owner) {
            $track->user()->associate($owner);
        }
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

    /** A campaign whose exam ran on `$examTrack`, without training 60 generations. */
    private function finishedCampaign(User $player, Track $examTrack): Campaign
    {
        $campaign = $this->service->start($player, $this->plan());
        $campaign->forceFill([
            'status' => Campaign::FINISHED,
            'exam' => ['tracks' => [['track_id' => $examTrack->id, 'role' => 'test']]],
        ])->save();

        return $campaign;
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/kampan')->assertRedirect('/login');
    }

    public function test_a_player_without_a_campaign_gets_the_pool_and_the_rules(): void
    {
        $response = $this->actingAs($this->player)->get('/kampan');

        $response->assertOk()->assertViewIs('campaign.show');
        $data = $response->viewData('data');

        $this->assertNull($data['campaign']);
        $this->assertSame($this->service->pool()->modelKeys(), $data['pool']);
        $this->assertSame([3, 60, 300], [$data['rules']['maxTracks'], $data['rules']['generations'], $data['rules']['cars']]);
        $this->assertEqualsCanonicalizing(array_map(fn (Track $t) => $t->id, $this->pool), $data['tracks']->keys()->all());
        foreach ($data['tracks'] as $track) {
            foreach (['id', 'name', 'length_m', 'width', 'height', 'cells'] as $key) {
                $this->assertArrayHasKey($key, $track);
            }
        }
    }

    public function test_an_exam_track_is_sent_only_once_the_campaign_is_finished(): void
    {
        $exam = $this->makeTrack('Zkouška', 30);
        $exam->forceFill(['is_exam' => true])->save();

        $campaign = $this->service->start($this->player, $this->plan());
        $campaign->forceFill(['exam' => ['tracks' => [['track_id' => $exam->id, 'role' => 'test']]]])->save();
        $training = $this->actingAs($this->player)->get('/kampan')->viewData('data');
        $this->assertArrayNotHasKey($exam->id, $training['tracks']->all());
        $this->assertNotContains($exam->id, $training['pool']);

        $campaign->forceFill(['status' => Campaign::FINISHED])->save();
        $finished = $this->actingAs($this->player)->get('/kampan')->viewData('data');
        $this->assertArrayHasKey($exam->id, $finished['tracks']->all());
        $this->assertNotContains($exam->id, $finished['pool']);
    }

    public function test_the_page_shows_the_players_own_latest_campaign(): void
    {
        $exam = $this->makeTrack('Zkouška', 30);
        $exam->forceFill(['is_exam' => true])->save();
        $older = $this->finishedCampaign($this->player, $exam);
        $latest = $this->finishedCampaign($this->player, $exam);
        $this->finishedCampaign(User::factory()->create(), $exam);

        $data = $this->actingAs($this->player)->get('/kampan')->viewData('data');

        $this->assertNotSame($older->id, $latest->id);
        $this->assertSame(['id' => $latest->id, 'status' => Campaign::FINISHED], $data['campaign']);
    }
}
