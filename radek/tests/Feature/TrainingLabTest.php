<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\Scoreboard;
use App\Services\TrainingService;
use App\Support\Lab;
use App\Support\LabResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The training lab: one population with an epoch budget that the user spends on the tracks
 * of their choice, the score table across the preset tracks, and the settings of a run.
 */
class TrainingLabTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Track $home;

    private Track $other;

    private Track $preset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->home = $this->makeTrack('Koridor', 20, $this->owner);
        $this->other = $this->makeTrack('Dlouhý koridor', 40, $this->owner);
        // A preset: it has a difficulty and no owner, and it counts towards the overall score.
        $this->preset = $this->makeTrack('Lehká', 30, null, 'easy');
    }

    private function makeTrack(string $name, int $length, ?User $owner, ?string $difficulty = null): Track
    {
        $track = new Track([
            'name' => $name,
            'is_public' => $owner === null,
            'width' => $length,
            'height' => 1,
            'cells' => str_repeat('#', $length - 1).'F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ]);
        $track->difficulty = $difficulty;
        $track->user()->associate($owner);
        $track->save();

        return $track;
    }

    private function makeRun(array $overrides = []): TrainingRun
    {
        $run = new TrainingRun($overrides + [
            'track_id' => $this->home->id,
            'population_size' => 8,
            'hidden_size' => 4,
            'mutation_rate' => 0.2,
            'mutation_strength' => 0.5,
            'seed' => 7,
        ]);
        $run->user()->associate($this->owner);
        $run->save();

        return $run;
    }

    private function train(TrainingRun $run, array $payload)
    {
        return $this->actingAs($this->owner)->postJson("/runs/{$run->id}/train", $payload);
    }

    public function test_training_never_goes_over_the_epoch_budget(): void
    {
        $run = $this->makeRun(['epochs' => 12]);

        $this->train($run, ['count' => 10])->assertStatus(202)->assertJsonPath('target', 10);
        $this->train($run, ['count' => 10])->assertStatus(202)->assertJsonPath('target', 12);

        $this->assertSame(12, $run->generations()->count());
        $this->assertSame(0, $run->refresh()->epochsLeft());
        $this->train($run, ['count' => 1])->assertStatus(422)->assertJsonFragment(['message' => 'Rozpočet 12 epoch je vyčerpaný. Zvýšit ho můžeš dole na stránce.']);
    }

    public function test_the_budget_can_be_raised_but_not_below_what_is_trained(): void
    {
        $run = $this->makeRun(['epochs' => 12]);
        app(TrainingService::class)->train($run, 12);

        $this->actingAs($this->owner)->patch("/runs/{$run->id}", ['name' => '', 'epochs' => 11])->assertSessionHasErrors('epochs');
        $this->actingAs($this->owner)->patch("/runs/{$run->id}", ['name' => '', 'epochs' => 40])->assertSessionHasNoErrors();

        $this->assertSame(40, $run->refresh()->epochs);
        $this->assertSame(28, $run->epochsLeft());
    }

    public function test_a_run_without_budget_does_not_move_to_another_track(): void
    {
        $run = $this->makeRun(['epochs' => 10]);
        app(TrainingService::class)->train($run, 10);

        $this->train($run, ['count' => 5, 'track' => $this->other->id])->assertStatus(422);

        $this->assertSame($this->home->id, $run->refresh()->track_id);
    }

    public function test_the_budget_cannot_go_under_what_is_being_trained_right_now(): void
    {
        Queue::fake();
        $run = $this->makeRun(['epochs' => 40]);
        $this->train($run, ['count' => 30])->assertStatus(202);

        $this->actingAs($this->owner)->patch("/runs/{$run->id}", ['name' => '', 'epochs' => 20])->assertSessionHasErrors('epochs');
        $this->actingAs($this->owner)->patch("/runs/{$run->id}", ['name' => '', 'epochs' => 30])->assertSessionHasNoErrors();
    }

    public function test_the_same_cars_move_to_another_track_and_every_generation_remembers_where_it_trained(): void
    {
        $run = $this->makeRun();

        $this->train($run, ['count' => 2])->assertStatus(202)->assertJsonPath('track', $this->home->id);
        $this->train($run, ['count' => 3, 'track' => $this->other->id])->assertStatus(202)->assertJsonPath('track', $this->other->id);

        $this->assertSame($this->other->id, $run->refresh()->track_id);
        $this->assertSame(
            [$this->home->id, $this->home->id, $this->other->id, $this->other->id, $this->other->id],
            $run->generations()->pluck('track_id')->all(),
        );
        // Generation 3 is bred from generation 2: the population carries on, it does not start again.
        $this->assertSame('elite', app(TrainingService::class)->lineage($run, $run->generations()->where('number', 3)->first(), 0)['kind']);
    }

    public function test_cars_cannot_move_while_they_are_training(): void
    {
        Queue::fake();
        $run = $this->makeRun();

        $this->train($run, ['count' => 5])->assertStatus(202);
        $this->train($run, ['count' => 5, 'track' => $this->other->id])->assertStatus(422)->assertJsonValidationErrors('track_id');

        $this->assertSame($this->home->id, $run->refresh()->track_id);
        $this->assertSame(5, $run->target_generation);
    }

    public function test_nobody_trains_on_a_private_track_of_someone_else(): void
    {
        $secret = $this->makeTrack('Tajná', 20, User::factory()->create());
        $run = $this->makeRun();

        $this->train($run, ['count' => 1, 'track' => $secret->id])->assertForbidden();
        $this->actingAs($this->owner)->get("/runs/{$run->id}?track={$secret->id}")->assertForbidden();
        $this->assertSame(0, $run->generations()->count());
    }

    public function test_every_generation_scores_its_best_car_on_the_preset_tracks(): void
    {
        $run = $this->makeRun();
        [$generation] = app(TrainingService::class)->train($run, 1);

        // The preset and the track the run stands on, nothing else.
        $this->assertEqualsCanonicalizing([$this->preset->id, $this->home->id], array_keys($generation->scores));

        $drive = $generation->scores[$this->preset->id];
        $this->assertSame(
            Scoreboard::points($drive['finished'], $drive['steps'], $drive['progress'], config('neuro.max_steps')),
            (float) $drive['points'],
        );
        // Only presets count towards the overall score, so here it is the one preset's points.
        $this->assertSame((float) $drive['points'], $generation->score);
        $this->assertSame($generation->finished_count > 0, $generation->scores[$this->home->id]['finished']);
    }

    public function test_points_reward_distance_first_and_then_speed(): void
    {
        $this->assertSame(0.0, Scoreboard::points(false, 150, 0.0, 1500));
        $this->assertSame(25.0, Scoreboard::points(false, 150, 0.5, 1500));
        // In the finish: 50 points for the whole track and up to 50 for the time.
        $this->assertSame(95.0, Scoreboard::points(true, 150, 1.0, 1500));
        $this->assertSame(50.0, Scoreboard::points(true, 1500, 1.0, 1500));
        $this->assertGreaterThan(Scoreboard::points(false, 150, 0.99, 1500), Scoreboard::points(true, 1499, 1.0, 1500));
    }

    public function test_the_record_of_a_track_comes_only_from_generations_trained_there(): void
    {
        $run = $this->makeRun(['population_size' => 30, 'epochs' => 40]);
        $service = app(TrainingService::class);
        $service->train($run, 15);
        $this->assertNotNull($service->record($this->home), 'The short corridor should be finished within 15 generations.');

        // The same cars have not trained on the other track, so it has no record yet.
        $this->assertNull($service->record($this->other));

        $service->request($run, 15, $this->other);
        $service->train($run->refresh(), 15);

        $record = $service->record($this->other);
        $this->assertNotNull($record);
        $this->assertGreaterThan(15, $record['generation']);
        $this->assertSame($run->id, $record['run']);
    }

    public function test_the_run_page_shows_a_generation_from_elsewhere_with_its_best_cars_visit_only(): void
    {
        $run = $this->makeRun();
        $service = app(TrainingService::class);
        $service->train($run, 1);
        $service->request($run, 1, $this->preset);
        $service->train($run->refresh(), 1);

        [$first, $second] = $this->actingAs($this->owner)->get("/runs/{$run->id}?track={$this->home->id}")->assertOk()->viewData('data')['generations'];

        $this->assertTrue($first['here']);
        $this->assertFalse($second['here']);
        $this->assertSame(0, $second['finished_count']);

        $visit = $run->generations()->where('number', 2)->first()->scores[$this->home->id];
        $this->assertSame($visit['finished'] ? $visit['steps'] : null, $second['best_time']);
    }

    public function test_a_generation_can_be_replayed_on_a_track_it_did_not_train_on(): void
    {
        $run = $this->makeRun();
        app(TrainingService::class)->train($run, 1);
        // On the other track the cars start three cells further, so the same weights draw other paths.
        $this->other->update(['start_x' => 3]);

        $home = $this->actingAs($this->owner)->getJson("/runs/{$run->id}/generations/1/replay")->assertOk()->json('cars');
        $away = $this->actingAs($this->owner)->getJson("/runs/{$run->id}/generations/1/replay?track={$this->other->id}")->assertOk()->json('cars');

        $this->assertCount(8, $away);
        $this->assertNotEquals(array_column($home, 'path'), array_column($away, 'path'));
        $this->actingAs($this->owner)->getJson("/runs/{$run->id}/generations/1/swarm?track={$this->other->id}")->assertOk()->assertJsonCount(8, 'cars');
    }

    public function test_the_score_table_lists_presets_and_trained_tracks_with_their_epochs(): void
    {
        $run = $this->makeRun();
        app(TrainingService::class)->train($run, 3);

        $board = app(TrainingService::class)->board($run->refresh());
        $rows = collect($board['rows'])->keyBy('id');

        $this->assertEqualsCanonicalizing([$this->preset->id, $this->home->id], $rows->keys()->all());
        $this->assertSame(3, $rows[$this->home->id]['epochs']);
        $this->assertFalse($rows[$this->home->id]['counts']);
        $this->assertSame(0, $rows[$this->preset->id]['epochs']);
        $this->assertTrue($rows[$this->preset->id]['counts']);
        $this->assertSame($run->latestGeneration->score, $board['score']);
    }

    public function test_the_run_page_offers_my_tracks_to_train_on_and_names_the_settings(): void
    {
        $run = $this->makeRun(['activation' => 'silu', 'optimizer' => 'strategy', 'epochs' => 40]);
        app(TrainingService::class)->train($run, 2);

        $response = $this->actingAs($this->owner)->get("/runs/{$run->id}")->assertOk()
            ->assertSeeInOrder(['Kde trénovat', 'Lehká', 'Koridor', 'Dlouhý koridor'])
            ->assertSeeInOrder(['Celkové skóre', 'Nastavení tréninku', 'SiLU', 'Evoluční strategie', 'Rozpočet epoch'])
            // The evolution strategy has no parents to pick and nothing to cross.
            ->assertDontSee('Výběr rodičů')->assertDontSee('Křížení');

        $data = $response->viewData('data');
        $this->assertSame([40, 38, $this->home->id, $this->home->id], [$data['epochs'], $data['epochsLeft'], $data['trackId'], $data['standsOn']]);
        $this->assertCount(2, $data['board']['rows']);
    }

    public function test_deleting_a_visited_track_keeps_the_history_of_the_run(): void
    {
        $run = $this->makeRun();
        $this->train($run, ['count' => 2])->assertStatus(202);
        $this->train($run, ['count' => 2, 'track' => $this->other->id])->assertStatus(202);
        $this->train($run, ['count' => 1, 'track' => $this->home->id])->assertStatus(202);

        $this->actingAs($this->owner)->delete(route('tracks.destroy', $this->other))->assertRedirect();

        // All five generations are still there; the two from the deleted track only forgot it.
        $run = $run->fresh();
        $this->assertSame([1, 2, 3, 4, 5], $run->generations()->pluck('number')->all());
        $this->assertSame([$this->home->id, $this->home->id, null, null, $this->home->id], $run->generations()->pluck('track_id')->all());

        $this->actingAs($this->owner)->get(route('runs.show', $run))->assertOk();
        $this->actingAs($this->owner)->getJson(route('runs.replay', [$run, 3]))->assertOk();
        $this->actingAs($this->owner)->get(route('tracks.index'))->assertOk();
    }

    public function test_my_runs_list_shows_the_epochs_and_the_overall_score(): void
    {
        $run = $this->makeRun(['epochs' => 40]);
        app(TrainingService::class)->train($run, 2);

        $score = number_format($run->fresh()->latestGeneration->score, 1, ',', ' ');
        $this->actingAs($this->owner)->get(route('runs.index'))->assertOk()
            ->assertSeeInOrder(['<b>2</b> z 40 epoch', '<b>'.$score.'</b> skóre'], false);
    }

    public function test_the_new_run_form_offers_every_choice_of_the_lab(): void
    {
        $page = $this->actingAs($this->owner)->get(route('runs.create', ['track' => $this->home->id]))->assertOk();

        foreach (['activation' => Lab::ACTIVATIONS, 'optimizer' => Lab::OPTIMIZERS, 'crossover' => Lab::CROSSOVERS, 'scoring' => Lab::SCORINGS] as $field => $choices) {
            foreach ($choices as $value => [$name, $what]) {
                $page->assertSee('name="'.$field.'" value="'.$value.'"', false)->assertSee($name)->assertSee($what);
            }
        }

        // The defaults are chosen, so the form can be sent as it is.
        $page->assertSee('name="activation" value="tanh" checked', false)
            ->assertSee('name="optimizer" value="genetic" checked', false)
            ->assertSee('name="epochs"', false)
            ->assertSee('name="elite_count"', false)
            ->assertSee('name="tournament_size"', false)
            ->assertSee('name="mutation_decay"', false);
    }

    public function test_the_new_run_form_shows_what_each_choice_scored_in_the_experiment(): void
    {
        // The expected numbers come straight from the file, not through LabResults, so a wrong match fails here.
        $variants = json_decode(file_get_contents(resource_path('lab-results.json')), true)['variants'];
        $score = fn (string $variant) => LabResults::points($variants[$variant]['score']);
        $page = $this->actingAs($this->owner)->get(route('runs.create', ['track' => $this->home->id]))->assertOk();

        $page->assertSee('Číslo u volby je průměrné celkové skóre z pokusu');
        // A measured choice carries its own score, the default choice the score of the baseline.
        foreach ([['activation', 'relu', 'relu'], ['optimizer', 'random', 'random'], ['scoring', 'speed', 'speed'], ['crossover', 'uniform', 'baseline']] as [$field, $value, $variant]) {
            $page->assertSeeInOrder(['name="'.$field.'" value="'.$value.'"', 'průměrné skóre v pokusu:</span> '.$score($variant)], false);
        }
        // Every hint names its own variant; a misspelled field would hide the sentence without an error.
        $page->assertSee('turnaj 3 dal '.$score('baseline').' bodu, turnaj 7 '.$score('tournament_7'));
        $page->assertSee('bez útlumu '.$score('baseline').' bodu, s útlumem 0,97 '.$score('decay_97'));
        $page->assertSee('dvě elity daly '.$score('baseline').' bodu, žádná elita '.$score('no_elites'));
        // Random search lost by about 30 points on every seed, far beyond chance, so it carries the down arrow.
        $page->assertSeeInOrder(['value="random"', $score('random').'<span class="verdict" aria-hidden="true">▼</span>'], false);
    }

    public function test_a_run_is_created_with_its_lab_settings(): void
    {
        $this->actingAs($this->owner)->post('/runs', [
            'track_id' => $this->home->id, 'population_size' => 20, 'hidden_size' => 5, 'mutation_rate' => 0.1, 'mutation_strength' => 0.5,
            'name' => 'Stáj ReLU', 'epochs' => 60, 'activation' => 'relu', 'optimizer' => 'strategy', 'crossover' => 'one_point',
            'scoring' => 'distance', 'elite_count' => 1, 'tournament_size' => 5, 'mutation_decay' => 0.95,
        ])->assertRedirect();

        $run = TrainingRun::latest('id')->first();
        $this->assertSame(
            ['Stáj ReLU', 60, 'relu', 'strategy', 'one_point', 'distance', 1, 5, 0.95],
            [$run->name, $run->epochs, $run->activation, $run->optimizer, $run->crossover, $run->scoring, $run->elite_count, $run->tournament_size, $run->mutation_decay],
        );
    }

    public function test_unknown_lab_settings_are_refused(): void
    {
        $base = ['track_id' => $this->home->id, 'population_size' => 20, 'hidden_size' => 5, 'mutation_rate' => 0.1, 'mutation_strength' => 0.5];

        foreach ([
            'activation' => 'gelu', 'optimizer' => 'adam', 'crossover' => 'two_point', 'scoring' => 'loss',
            'elite_count' => 20, 'tournament_size' => 1, 'mutation_decay' => 0.5, 'epochs' => 5,
        ] as $field => $value) {
            $this->actingAs($this->owner)->post('/runs', $base + [$field => $value])->assertSessionHasErrors($field);
        }

        $this->assertSame(0, TrainingRun::count());
    }

    public function test_a_run_without_lab_settings_gets_the_defaults(): void
    {
        $run = $this->makeRun();

        $this->assertSame(
            ['tanh', 'genetic', 'uniform', 'distance_time', 2, 3, 1.0, 100],
            [$run->activation, $run->optimizer, $run->crossover, $run->scoring, $run->elite_count, $run->tournament_size, $run->mutation_decay, $run->epochs],
        );
        $this->assertSame($run->only(['activation', 'epochs']), $run->fresh()->only(['activation', 'epochs']));
    }

    public function test_a_transferred_brain_keeps_the_activation_it_was_trained_with(): void
    {
        $source = $this->makeRun(['activation' => 'relu', 'hidden_size' => 7]);
        app(TrainingService::class)->train($source, 1);

        $this->actingAs($this->owner)->post('/runs', [
            'track_id' => $this->other->id, 'population_size' => 10, 'hidden_size' => 4, 'mutation_rate' => 0.1, 'mutation_strength' => 0.5,
            'activation' => 'tanh', 'parent_run_id' => $source->id,
        ])->assertRedirect();

        $run = TrainingRun::latest('id')->first();
        $this->assertSame(['relu', 7], [$run->activation, $run->hidden_size]);
    }

    public function test_mutation_decay_makes_later_generations_change_less(): void
    {
        $steady = $this->makeRun(['mutation_rate' => 0.5, 'elite_count' => 0]);
        $decaying = $this->makeRun(['mutation_rate' => 0.5, 'elite_count' => 0, 'mutation_decay' => 0.9]);
        $service = app(TrainingService::class);
        $service->train($steady, 6);
        $service->train($decaying, 6);

        // The same seed draws the same mutations; with decay each one is 0.9^5 as big in generation 6.
        $size = fn (TrainingRun $run) => abs($service->lineage($run, $run->generations()->where('number', 6)->first(), 3)['mutations'][0]['delta']);
        $steadyFirst = abs($service->lineage($steady, $steady->generations()->where('number', 2)->first(), 3)['mutations'][0]['delta']);
        $decayingFirst = abs($service->lineage($decaying, $decaying->generations()->where('number', 2)->first(), 3)['mutations'][0]['delta']);

        $this->assertEqualsWithDelta($steadyFirst * 0.9, $decayingFirst, 0.0002);
        $this->assertGreaterThan(0.0, $size($decaying));
    }

    public function test_lineage_tells_how_a_car_of_the_evolution_strategy_and_of_random_search_was_made(): void
    {
        $service = app(TrainingService::class);

        $strategy = $this->makeRun(['optimizer' => 'strategy']);
        $service->train($strategy, 2);
        $mutant = $service->lineage($strategy, $strategy->generations()->where('number', 2)->first(), 5);
        $this->assertSame('mutant', $mutant['kind']);
        $this->assertCount(count($mutant['genome']), $mutant['from']['genome']);
        $this->assertLessThanOrEqual(2, $mutant['from']['rank']); // the best quarter of 8 cars

        $random = $this->makeRun(['optimizer' => 'random']);
        $service->train($random, 2);
        $generation = $random->generations()->where('number', 2)->first();
        $this->assertSame('random', $service->lineage($random, $generation, 5)['kind']);
        // A randomly drawn car has no ancestors; an elite still leads back to generation 1.
        $this->assertCount(1, $service->ancestry($random, $generation, 5));
        $this->assertCount(2, $service->ancestry($random, $generation, 0));
    }

    public function test_lineage_tells_what_a_car_of_the_policy_gradient_is(): void
    {
        $service = app(TrainingService::class);
        $run = $this->makeRun(['optimizer' => 'policy_gradient']);
        $service->train($run, 3);
        $generation = $run->generations()->where('number', 3)->first();

        $this->assertSame('policy', $service->lineage($run, $generation, 0)['kind']);
        $this->assertSame('sample', $service->lineage($run, $generation, 5)['kind']);
        // Every car leads back along the policy: car 1 of each generation, down to generation 1.
        $this->assertSame(
            [[3, 5, 'sample'], [2, 0, 'policy'], [1, 0, 'random']],
            array_map(fn (array $step) => [$step['generation'], $step['car'], $step['kind']], $service->ancestry($run, $generation, 5)),
        );
    }

    public function test_a_run_whose_population_changed_trains_on_with_the_new_size(): void
    {
        $service = app(TrainingService::class);
        $run = $this->makeRun();
        $service->train($run, 1);
        $before = $run->population_size;

        $run->update(['population_size' => $before + 6]);
        [$grown] = $service->train($run, 1);
        $run->update(['population_size' => $before - 3]);
        [$shrunk] = $service->train($run, 1);

        $this->assertCount($before + 6, $grown->genomes);
        $this->assertCount($before - 3, $shrunk->genomes);
        // The lineage of a resized generation can still be told: the step is run again with its size.
        $this->assertSame('elite', $service->lineage($run, $grown, 0)['kind']);
        $this->assertSame('child', $service->lineage($run, $shrunk, $before - 4)['kind']);
    }

    public function test_the_activation_changes_how_the_same_weights_drive(): void
    {
        $service = app(TrainingService::class);
        $tanh = $this->makeRun();
        $relu = $this->makeRun(['activation' => 'relu']);
        [$a] = $service->train($tanh, 1);
        [$b] = $service->train($relu, 1);

        // The same seed gives the same first weights, the other activation another drive.
        $this->assertSame($a->genomes, $b->genomes);
        $this->assertNotSame($a->fitness, $b->fitness);
    }
}
