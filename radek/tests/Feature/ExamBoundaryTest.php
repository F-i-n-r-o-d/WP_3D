<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Neuro\NeuralNetwork;
use App\Services\Scoreboard;
use App\Services\StarterTrial;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExamBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Track $normal;

    private Track $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create();

        // A normal preset track (public, difficulty set) and the exam track (public,
        // flagged is_exam, with the Nordschleife circuit key). Both would be listed
        // and scored like presets, so every check proves the is_exam boundary.
        $this->normal = $this->makeTrack(null, ['name' => 'Koridor', 'difficulty' => 'easy']);
        $this->exam = $this->makeTrack(null, [
            'name' => 'Nordschleife',
            'is_exam' => true,
            'circuit' => 'nordschleife',
            'difficulty' => 'hard',
        ]);
    }

    private function makeTrack(?User $owner, array $attributes = []): Track
    {
        $attributes += [
            'name' => 'Koridor',
            'is_public' => true,
            'width' => 10,
            'height' => 1,
            'cells' => str_repeat('#', 9).'F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ];
        $track = new Track($attributes);
        if (array_key_exists('difficulty', $attributes)) {
            $track->difficulty = $attributes['difficulty'];
        }
        $track->user()->associate($owner);
        $track->save();

        return $track;
    }

    private function makeRun(Track $track): TrainingRun
    {
        $run = new TrainingRun([
            'track_id' => $track->id,
            'population_size' => 8,
            'hidden_size' => 4,
            'mutation_rate' => 0.2,
            'mutation_strength' => 0.5,
            'seed' => 7,
            'epochs' => 40,
        ]);
        $run->user()->associate($this->me);
        $run->target_generation = 0;
        $run->save();

        return $run;
    }

    /** A starter run (no owner) on the given track, with one generation. */
    private function makeStarter(Track $track): TrainingRun
    {
        $run = new TrainingRun([
            'track_id' => $track->id,
            'population_size' => 4,
            'hidden_size' => 4,
            'mutation_rate' => 0.2,
            'mutation_strength' => 0.5,
            'seed' => 3,
        ]);
        $run->save();

        $length = NeuralNetwork::genomeLength(config('neuro.inputs'), $run->hidden_size, config('neuro.outputs'));
        $run->generations()->create([
            'number' => 1,
            'genomes' => [array_fill(0, $length, 0.0)],
            'fitness' => [0.0],
            'best_fitness' => 0.0,
            'avg_fitness' => 0.0,
            'finished_count' => 0,
            'best_time' => null,
        ]);

        return $run;
    }

    /** A generation with a lap, on the given track, as if it had been trained there. */
    private function addGeneration(TrainingRun $run, int $trackId, int $bestTime): void
    {
        $run->generations()->create([
            'number' => $run->lastGenerationNumber() + 1,
            'track_id' => $trackId,
            'genomes' => [[]],
            'fitness' => [1.0],
            'best_fitness' => 1.0,
            'avg_fitness' => 1.0,
            'finished_count' => 1,
            'best_time' => $bestTime,
        ]);
    }

    public function test_the_run_creation_form_for_an_exam_track_is_not_found(): void
    {
        $this->actingAs($this->me)
            ->get("/runs/create?track={$this->exam->id}")
            ->assertNotFound();
    }

    public function test_a_run_cannot_be_created_on_an_exam_track(): void
    {
        $this->actingAs($this->me)
            ->post('/runs', [
                'track_id' => $this->exam->id,
                'population_size' => 10,
                'hidden_size' => 4,
                'mutation_rate' => 0.2,
                'mutation_strength' => 0.5,
            ])
            ->assertSessionHasErrors('track_id');

        $this->assertDatabaseCount('training_runs', 0);
    }

    public function test_the_exam_track_page_is_not_found(): void
    {
        $this->actingAs($this->me)
            ->get("/tracks/{$this->exam->id}")
            ->assertNotFound();
    }

    public function test_a_run_standing_on_the_exam_track_is_not_found(): void
    {
        $run = $this->makeRun($this->exam);

        $this->actingAs($this->me)
            ->get("/runs/{$run->id}")
            ->assertNotFound();
    }

    public function test_the_exam_track_is_not_listed_on_home_or_tracks_and_train_tracks_scoreboard_and_records(): void
    {
        $run = $this->makeRun($this->normal);

        $home = $this->actingAs($this->me)->get('/');
        $home->assertOk()
            ->assertSee($this->normal->name)
            ->assertDontSee($this->exam->name);
        $home->assertViewHas('presets', fn ($tracks) => $tracks->contains('id', $this->normal->id)
            && ! $tracks->contains('id', $this->exam->id));

        $tracks = $this->actingAs($this->me)->get('/tracks');
        $tracks->assertOk()
            ->assertSee($this->normal->name)
            ->assertDontSee($this->exam->name);
        $tracks->assertViewHas('presets', fn ($tracks) => $tracks->contains('id', $this->normal->id)
            && ! $tracks->contains('id', $this->exam->id));

        $show = $this->actingAs($this->me)->get("/runs/{$run->id}");
        $show->assertOk();
        $show->assertViewHas('trainTracks', fn ($tracks) => $tracks->contains('id', $this->normal->id)
            && ! $tracks->contains('id', $this->exam->id));

        $scoreTracks = Scoreboard::tracks();
        $this->assertTrue($scoreTracks->contains('id', $this->normal->id));
        $this->assertFalse($scoreTracks->contains('id', $this->exam->id));

        $records = Track::records();
        $this->assertFalse($records->has($this->exam->id));
    }

    public function test_records_exclude_the_exam_track(): void
    {
        $run = $this->makeRun($this->normal);
        $this->addGeneration($run, $this->normal->id, 15);
        $this->addGeneration($run, $this->exam->id, 10);

        $records = Track::records()->all();

        $this->assertArrayHasKey($this->normal->id, $records);
        $this->assertArrayNotHasKey($this->exam->id, $records);
    }

    public function test_switching_a_run_to_the_exam_track_is_refused(): void
    {
        $run = $this->makeRun($this->normal);
        $before = $run->target_generation;

        $this->actingAs($this->me)
            ->post("/runs/{$run->id}/train", ['count' => 1, 'track' => $this->exam->id])
            ->assertNotFound();

        $run->refresh();
        $this->assertSame($before, $run->target_generation);
        $this->assertSame($this->normal->id, $run->track_id);
    }

    public function test_the_training_service_request_refuses_the_exam_track(): void
    {
        $run = $this->makeRun($this->normal);
        $before = $run->target_generation;

        try {
            app(TrainingService::class)->request($run, 1, $this->exam);
            $this->fail('TrainingService::request accepted the exam track.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('track_id', $exception->errors());
        }

        $run->refresh();
        $this->assertSame($before, $run->target_generation);
        $this->assertSame($this->normal->id, $run->track_id);
    }

    public function test_the_race_page_and_laps_on_the_exam_track_are_not_found(): void
    {
        $run = $this->makeRun($this->normal);

        $this->actingAs($this->me)
            ->get("/runs/{$run->id}/race?track={$this->exam->id}")
            ->assertNotFound();

        $this->actingAs($this->me)
            ->post("/runs/{$run->id}/laps?track={$this->exam->id}", ['inputs' => '555'])
            ->assertNotFound();

        $this->assertDatabaseCount('race_laps', 0);
    }

    public function test_training_on_a_normal_track_does_not_score_the_exam_track(): void
    {
        $run = $this->makeRun($this->normal);
        [$generation] = app(TrainingService::class)->train($run, 1);

        $this->assertArrayHasKey($this->normal->id, $generation->scores);
        $this->assertArrayNotHasKey($this->exam->id, $generation->scores);
    }

    public function test_the_starter_trial_ignores_starters_on_exam_tracks(): void
    {
        $normalStarter = $this->makeStarter($this->normal);
        $examStarter = $this->makeStarter($this->exam);

        $rows = (new StarterTrial)->onTrack($this->normal);
        $ids = array_column($rows, 'id');

        $this->assertContains($normalStarter->id, $ids);
        $this->assertNotContains($examStarter->id, $ids);
    }
}
