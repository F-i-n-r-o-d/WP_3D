<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use Database\Seeders\PresetTrackSeeder;
use Database\Seeders\PretrainedRunSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->assertSame(2, TrainingRun::whereNull('user_id')->count());
        $this->assertCount(1, $this->pretrained('monza')->latestGeneration->genomes);
        $this->assertCount(1, $this->pretrained()->latestGeneration->genomes);
    }

    public function test_starting_from_the_pretrained_model_takes_its_car_and_hidden_size(): void
    {
        $model = json_decode(file_get_contents(database_path('data/pretrained.json')), true);

        $this->actingAs($this->me)->post('/runs', $this->runData($this->preset('medium'), ['parent_run_id' => $this->pretrained()->id]));

        $run = $this->me->trainingRuns()->firstOrFail();
        $this->assertSame($model['hidden'], $run->hidden_size, 'hidden_size 4 from the form must be replaced by the source.');
        [$first] = app(TrainingService::class)->train($run, 1);
        $this->assertSame($model['genome'], $first->genomes[0]);
    }

    public function test_pretrained_start_beats_random_start_on_the_easy_track(): void
    {
        $service = app(TrainingService::class);
        $track = $this->preset('easy');

        $this->actingAs($this->me)->post('/runs', $this->runData($track, ['hidden_size' => 6]));
        $this->actingAs($this->me)->post('/runs', $this->runData($track, ['parent_run_id' => $this->pretrained()->id]));
        [$random, $transferred] = $this->me->trainingRuns()->orderBy('id')->get()->all();

        $this->assertSame(0, $service->train($random, 1)[0]->finished_count);
        $this->assertGreaterThan(0, $service->train($transferred, 1)[0]->finished_count);
    }

    public function test_monza_starter_finishes_in_the_first_generation(): void
    {
        $track = $this->preset('monza');
        $this->actingAs($this->me)->get('/runs/create?track='.$track->id)
            ->assertOk()->assertSee('Předtrénovaný model (Monza)');
        $this->actingAs($this->me)->post('/runs', $this->runData($track, ['parent_run_id' => $this->pretrained('monza')->id]))
            ->assertRedirect();

        $run = $this->me->trainingRuns()->sole();
        [$generation] = app(TrainingService::class)->train($run, 1);
        $this->assertGreaterThan(0, $generation->finished_count);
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

        $this->actingAs($this->me)->get("/runs/{$run->id}")->assertSee('začíná z: Předtrénovaný model (Lehká)');
    }

    public function test_nobody_can_open_or_train_the_pretrained_run_directly(): void
    {
        $this->actingAs($this->me)->get('/runs/'.$this->pretrained()->id)->assertForbidden();
        $this->actingAs($this->me)->postJson('/runs/'.$this->pretrained()->id.'/train', ['count' => 1])->assertForbidden();
    }
}
