<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use Database\Seeders\PresetTrackSeeder;
use Database\Seeders\PretrainedRunSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PresetTrackSeeder::class, PretrainedRunSeeder::class]);
        $this->me = User::factory()->create();
    }

    private function pretrained(string $difficulty = 'easy'): TrainingRun
    {
        return TrainingRun::whereNull('user_id')->whereBelongsTo($this->preset($difficulty))->sole();
    }

    private function preset(string $difficulty): Track
    {
        return Track::where('difficulty', $difficulty)->firstOrFail();
    }

    private function runData(Track $track, array $overrides = []): array
    {
        return $overrides + [
            'track_id' => $track->id, 'population_size' => 10, 'hidden_size' => 4,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.3, 'seed' => 5,
        ];
    }

    public function test_seeder_stores_one_generation_per_pretrained_car(): void
    {
        $this->seed(PretrainedRunSeeder::class);

        foreach (['easy', 'medium', 'hard', 'monza'] as $difficulty) {
            $starter = $this->pretrained($difficulty);
            $generation = $starter->generations()->sole();
            $this->assertCount(1, $generation->genomes);
            $this->assertSame(1, $generation->finished_count);
        }
    }

    public function test_starting_from_the_pretrained_model_takes_its_car_and_hidden_size(): void
    {
        $model = json_decode(file_get_contents(database_path('data/pretrained.json')), true);

        $this->actingAs($this->me)->post('/runs', $this->runData($this->preset('medium'), ['parent_run_id' => $this->pretrained()->id]));

        $run = $this->me->trainingRuns()->firstOrFail();
        $this->assertSame($model['hidden'], $run->hidden_size, 'hidden_size 4 from the form must be replaced by the source.');
        // A new run trains at once, so the first generation comes from the stored run, not from another train() call.
        $first = $run->generations()->where('number', 1)->sole();
        $this->assertSame($model['genome'], $first->genomes[0]);
    }

    public function test_pretrained_start_beats_random_start_on_the_easy_track(): void
    {
        $track = $this->preset('easy');

        $this->actingAs($this->me)->post('/runs', $this->runData($track, ['hidden_size' => 6]));
        $this->actingAs($this->me)->post('/runs', $this->runData($track, ['parent_run_id' => $this->pretrained()->id]));
        [$random, $transferred] = $this->me->trainingRuns()->orderBy('id')->get()->all();

        // Both runs train from the start by themselves; compare what their first generation did.
        $this->assertSame(0, $random->generations()->where('number', 1)->sole()->finished_count);
        $this->assertGreaterThan(0, $transferred->generations()->where('number', 1)->sole()->finished_count);
    }

    #[DataProvider('starterTracks')]
    public function test_matching_starter_is_listed_first_and_finishes_generation_one(string $difficulty): void
    {
        $track = $this->preset($difficulty);
        $starter = $this->pretrained($difficulty);
        $this->actingAs($this->me)->get('/runs/create?track='.$track->id)
            ->assertOk()->assertViewHas('sources', fn ($sources) => $sources->first()->is($starter));
        $this->actingAs($this->me)->post('/runs', $this->runData($track, ['parent_run_id' => $starter->id]))
            ->assertRedirect();

        [$generation] = app(TrainingService::class)->train($this->me->trainingRuns()->sole(), 1);
        $this->assertGreaterThan(0, $generation->finished_count);
        $this->assertLessThanOrEqual($starter->latestGeneration->best_time, $generation->best_time);
    }

    public static function starterTracks(): array
    {
        return [['easy'], ['medium'], ['hard'], ['monza']];
    }

    public function test_someone_elses_run_cannot_be_a_source(): void
    {
        $other = User::factory()->create();
        $theirs = new TrainingRun($this->runData($this->preset('easy')));
        $theirs->user()->associate($other);
        $theirs->save();
        app(TrainingService::class)->train($theirs, 1);

        $this->actingAs($this->me)->post('/runs', $this->runData($this->preset('easy'), ['parent_run_id' => $theirs->id]))
            ->assertSessionHasErrors('parent_run_id');
        $this->assertSame(0, $this->me->trainingRuns()->count());
    }

    public function test_a_source_without_generations_is_refused(): void
    {
        $empty = new TrainingRun($this->runData($this->preset('easy')));
        $empty->user()->associate($this->me);
        $empty->save();

        $this->actingAs($this->me)->post('/runs', $this->runData($this->preset('easy'), ['parent_run_id' => $empty->id]))
            ->assertSessionHasErrors('parent_run_id');
    }

    public function test_form_lists_the_pretrained_model_and_my_runs_and_the_run_page_names_the_source(): void
    {
        $this->actingAs($this->me)->get('/runs/create?track='.$this->preset('hard')->id)
            ->assertOk()->assertSee('Předtrénovaný model (Lehká)');

        $this->actingAs($this->me)->post('/runs', $this->runData($this->preset('hard'), ['parent_run_id' => $this->pretrained()->id]));
        $run = $this->me->trainingRuns()->firstOrFail();

        $this->actingAs($this->me)->get("/runs/{$run->id}")->assertSeeInOrder(['Začíná z', 'Předtrénovaný model (Lehká)']);
    }

    public function test_nobody_can_open_or_train_the_pretrained_run_directly(): void
    {
        $this->actingAs($this->me)->get('/runs/'.$this->pretrained()->id)->assertForbidden();
        $this->actingAs($this->me)->postJson('/runs/'.$this->pretrained()->id.'/train', ['count' => 1])->assertForbidden();
    }

    public function test_track_page_tries_every_starter_and_links_the_best_one(): void
    {
        $track = $this->preset('medium');

        $page = $this->actingAs($this->me)->get(route('tracks.show', ['track' => $track, 'trial' => 1]));

        $page->assertOk()->assertViewHas('trial', function (array $trial) {
            // One row per starter, finishers first; the Průsmyk starter finishes Kaňon too.
            return count($trial) === 4 && $trial[0]['finished'] && in_array('Průsmyk', array_column($trial, 'name'), true);
        });
        $best = $page->viewData('trial')[0];
        $page->assertSee(route('runs.create', ['track' => $track->id, 'starter' => $best['id']]));
        $this->assertSame(0, $this->me->trainingRuns()->count(), 'Trying starters must not save runs.');
    }

    public function test_track_page_does_not_run_the_trial_unless_asked(): void
    {
        $this->get(route('tracks.show', $this->preset('easy')))
            ->assertOk()->assertViewHas('trial', null)->assertSee('Vyzkoušet modely na této trati');
    }

    public function test_starter_link_preselects_that_model_in_the_run_form(): void
    {
        $track = $this->preset('medium');
        $starter = $this->pretrained('hard');

        $this->actingAs($this->me)->get('/runs/create?track='.$track->id.'&starter='.$starter->id)
            ->assertOk()->assertViewHas('starterId', $starter->id);
    }
}
