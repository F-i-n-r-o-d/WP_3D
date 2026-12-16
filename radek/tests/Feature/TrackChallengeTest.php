<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use App\Support\LapTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackChallengeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $stranger;

    private Track $track;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['name' => 'Tomáš']);
        $this->stranger = User::factory()->create(['name' => 'Petra']);

        $this->track = new Track([
            'name' => 'Koridor',
            'width' => 10,
            'height' => 1,
            'cells' => str_repeat('#', 9).'F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ]);
        $this->track->user()->associate($this->owner);
        $this->track->save();
    }

    private function makeRun(int $population = 6, int $seed = 3): TrainingRun
    {
        $run = new TrainingRun([
            'track_id' => $this->track->id,
            'population_size' => $population,
            'hidden_size' => 4,
            'mutation_rate' => 0.1,
            'mutation_strength' => 0.3,
            'seed' => $seed,
        ]);
        $run->user()->associate($this->owner);
        $run->save();

        return $run;
    }

    /** Two runs on the same track; with these seeds only the second one reaches the finish. */
    private function pairWithRecord(): array
    {
        $first = $this->makeRun(seed: 3);
        $second = $this->makeRun(seed: 11);
        app(TrainingService::class)->train($first, 4);
        app(TrainingService::class)->train($second, 4);

        return [$first, $second];
    }

    /** Smallest best_time over all generations of the track's runs. */
    private function fastestBestTime(): ?int
    {
        return Generation::whereIn('training_run_id', $this->track->trainingRuns()->select('id'))
            ->whereNotNull('best_time')
            ->min('best_time');
    }

    public function test_show_without_a_finished_run_has_null_record_and_no_medals_earned(): void
    {
        $this->makeRun(seed: 3);

        $response = $this->actingAs($this->owner)->get(route('tracks.show', $this->track))->assertOk();

        $this->assertNull($response->viewData('record'));
        $this->assertNull($response->viewData('myBest'));
        $this->assertSame([], $response->viewData('earned'));
        $this->assertCount(4, $response->viewData('medals'));
        $response->assertSee('Buď první v cíli');
    }

    public function test_show_after_a_record_exists_shows_the_record_and_earned_medals(): void
    {
        $this->pairWithRecord();

        $fastest = $this->fastestBestTime();

        $response = $this->actingAs($this->owner)->get(route('tracks.show', $this->track))->assertOk();

        $record = $response->viewData('record');
        $this->assertSame($fastest, $record['steps']);
        $this->assertSame($fastest, $response->viewData('myBest'));
        $this->assertSame(['bronze', 'silver', 'gold', 'record'], $response->viewData('earned'));
        $response->assertSee('Poraz rekord');
        $response->assertSee('splněno');
    }

    public function test_stranger_sees_a_public_track_page_without_my_best_or_earned_medals(): void
    {
        $this->pairWithRecord();

        $this->track->is_public = true;
        $this->track->save();

        $response = $this->actingAs($this->stranger)->get(route('tracks.show', $this->track))->assertOk();

        $this->assertNull($response->viewData('myBest'));
        $this->assertSame([], $response->viewData('earned'));
        $response->assertDontSee('splněno');
    }

    public function test_records_returns_the_fastest_best_time_keyed_by_track_id(): void
    {
        $this->pairWithRecord();

        $fastest = $this->fastestBestTime();

        $records = Track::records();

        $this->assertSame($fastest, $records[$this->track->id]);
    }

    public function test_records_does_not_contain_a_track_without_a_finished_lap(): void
    {
        $other = new Track([
            'name' => 'Prázdná',
            'width' => 10,
            'height' => 1,
            'cells' => str_repeat('.', 10),
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ]);
        $other->user()->associate($this->owner);
        $other->save();

        $this->assertArrayNotHasKey($other->id, Track::records());
    }

    public function test_surfaces_returns_czech_names_of_the_cells_on_the_track(): void
    {
        $mixed = new Track([
            'name' => 'Mixed',
            'width' => 10,
            'height' => 1,
            'cells' => '#m#i#w#b#F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ]);

        $this->assertSame(['bláto', 'led', 'voda', 'most'], $mixed->surfaces());
        $this->assertSame([], $this->track->surfaces());
    }

    public function test_new_run_form_shows_the_record_to_beat(): void
    {
        $form = route('runs.create', ['track' => $this->track->id]);
        $this->actingAs($this->owner)->get($form)->assertOk()->assertSee('Buď první v cíli');

        $this->pairWithRecord();

        $this->actingAs($this->owner)->get($form)->assertOk()
            ->assertSee('Poraz rekord')
            ->assertSee(LapTime::format($this->fastestBestTime()));
    }

    public function test_index_exposes_the_track_record_after_a_record_exists(): void
    {
        $this->pairWithRecord();

        $response = $this->actingAs($this->owner)->get(route('tracks.index'))->assertOk();

        $records = $response->viewData('records');

        $this->assertArrayHasKey($this->track->id, $records);
    }
}
