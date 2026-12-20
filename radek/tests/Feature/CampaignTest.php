<?php

namespace Tests\Feature;

use App\Campaign\Plan;
use App\Jobs\TrainCampaignJob;
use App\Models\Campaign;
use App\Models\Generation;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Neuro\Simulation;
use App\Services\CampaignService;
use Illuminate\Contracts\Queue\Factory;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * The campaign: a plan fixed before training, a run that follows it in the background,
 * and the final test of the best cars on tracks they never trained on.
 */
class CampaignTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    /** @var list<Track> the tracks a plan may train on */
    private array $pool;

    private Track $exam;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->player = User::factory()->create();
        $this->pool = array_map(
            fn (int $length) => $this->makeTrack("Koridor {$length}", $length),
            [36, 40, 44, 24, 28],
        );
        $this->exam = $this->makeTrack('Zkouška', 32, exam: true);
    }

    /** A straight corridor: the car starts at its left end and the finish is the last cell. */
    private function makeTrack(string $name, int $length, ?User $owner = null, bool $exam = false, ?int $maxSteps = null): Track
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
            'is_exam' => $exam,
            'max_steps' => $maxSteps,
        ]);
        $track->user()->associate($owner);
        $track->save();

        return $track;
    }

    /**
     * A plan that is cheap to train: the big population lives for one generation only.
     * Phases: generation 1 on the first track, 2 to 59 on the second, 60 on the third.
     * By default it trains on the three longest corridors, so the test tracks are all shorter:
     * nothing in the test is outside what the cars saw in training.
     */
    private function plan(array $changes = [], ?array $tracks = null): Plan
    {
        $tracks ??= [$this->pool[0], $this->pool[1], $this->pool[2]];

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

    private function service(): CampaignService
    {
        return app(CampaignService::class);
    }

    /** Starts a campaign with a fixed seed, so its training and its test tracks are the same every time. */
    private function start(?Plan $plan = null, ?User $player = null): Campaign
    {
        $campaign = $this->service()->start($player ?? $this->player, $plan ?? $this->plan());
        $campaign->run->update(['seed' => 7]);

        return $campaign;
    }

    private function trained(?Plan $plan = null): Campaign
    {
        $campaign = $this->start($plan);
        (new TrainCampaignJob($campaign->id))->handle($this->service());

        return $campaign->refresh();
    }

    public function test_the_pool_is_the_tracks_the_app_ships_with_without_the_exam(): void
    {
        $this->makeTrack('Moje trať', 20, $this->player);

        $this->assertSame(array_column($this->pool, 'id'), $this->service()->pool()->pluck('id')->all());
    }

    public function test_starting_writes_the_whole_plan_on_a_new_run_and_queues_the_training(): void
    {
        $plan = $this->plan(['start' => 'brain_2', 'method' => 'policy_gradient']);

        $campaign = $this->service()->start($this->player, $plan);

        $this->assertTrue($campaign->isTraining());
        $this->assertSame($plan->toArray(), $campaign->refresh()->plan);
        $this->assertEquals($plan, $campaign->toPlan());

        $run = $campaign->run;
        $this->assertSame($this->player->id, $run->user_id);
        $this->assertSame($this->pool[0]->id, $run->track_id);
        $this->assertSame(280, $run->population_size);
        $this->assertSame(Plan::HIDDEN, $run->hidden_size);
        $this->assertSame('policy_gradient', $run->optimizer);
        $this->assertSame('brain_2', $run->starter);
        $this->assertSame($plan->schedule(), array_map(floatval(...), $run->mutation_schedule));
        $this->assertSame(Plan::GENERATIONS, $run->epochs);
        $this->assertSame(Plan::GENERATIONS, $run->target_generation);
        $this->assertTrue($run->campaign->is($campaign));

        Queue::assertPushed(TrainCampaignJob::class, fn (TrainCampaignJob $job) => $job->campaignId === $campaign->id);
    }

    public function test_a_plan_with_style_speed_creates_training_run_with_scoring_speed(): void
    {
        $plan = Plan::fromArray(['start' => 'scratch', 'method' => 'genetic', 'curve' => 'decay', 'style' => 'speed', 'phases' => [
            ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 280],
            ['track_id' => $this->pool[1]->id, 'generations' => 58, 'cars' => 10],
            ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 10],
        ]]);

        $campaign = $this->service()->start($this->player, $plan);

        $run = $campaign->run;
        $this->assertSame('speed', $run->scoring);
        $this->assertSame('speed', $plan->style());
    }

    public function test_a_plan_without_style_defaults_to_distance_time(): void
    {
        $plan = Plan::fromArray(['start' => 'scratch', 'method' => 'genetic', 'curve' => 'decay', 'phases' => [
            ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 280],
            ['track_id' => $this->pool[1]->id, 'generations' => 58, 'cars' => 10],
            ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 10],
        ]]);

        $this->assertSame('distance_time', $plan->style());

        $campaign = $this->service()->start($this->player, $plan);

        $run = $campaign->run;
        $this->assertSame('distance_time', $run->scoring);
    }

    public function test_an_unknown_style_is_rejected(): void
    {
        try {
            Plan::fromArray(['start' => 'scratch', 'method' => 'genetic', 'curve' => 'decay', 'style' => 'invalid', 'phases' => [
                ['track_id' => $this->pool[0]->id, 'generations' => 1, 'cars' => 280],
                ['track_id' => $this->pool[1]->id, 'generations' => 58, 'cars' => 10],
                ['track_id' => $this->pool[2]->id, 'generations' => 1, 'cars' => 10],
            ]]);
            $this->fail('Expected InvalidArgumentException to be thrown.');
        } catch (\InvalidArgumentException $e) {
            // Expected
        }
    }

    public function test_a_campaign_from_scratch_has_no_starter(): void
    {
        $this->assertNull($this->service()->start($this->player, $this->plan())->run->starter);
    }

    public function test_a_plan_may_not_train_on_a_track_outside_the_pool(): void
    {
        $own = $this->makeTrack('Moje trať', 20, $this->player);

        foreach ([$own, $this->exam] as $outside) {
            try {
                $this->service()->start($this->player, $this->plan(tracks: [$this->pool[0], $outside, $this->pool[2]]));
                $this->fail('A track outside the pool was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('phases', $exception->errors());
            }
        }

        $this->assertSame(0, Campaign::count());
        $this->assertSame(0, TrainingRun::count());
        Queue::assertNothingPushed();
    }

    public function test_a_player_trains_one_campaign_at_a_time(): void
    {
        $this->start();

        try {
            $this->start();
            $this->fail('A second campaign started while the first one trains.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('campaign', $exception->errors());
        }

        // Another player is not affected.
        $this->start(player: User::factory()->create());
        $this->assertSame(2, Campaign::count());
    }

    public function test_the_database_refuses_a_second_campaign_in_training(): void
    {
        $first = $this->start();
        $run = $first->run->replicate();
        $run->user()->associate($this->player);
        $run->save();

        $second = new Campaign(['plan' => $first->plan]);
        $second->user()->associate($this->player);
        $second->run()->associate($run);

        $this->expectException(UniqueConstraintViolationException::class);

        $second->save();
    }

    public function test_training_follows_the_plan_generation_by_generation(): void
    {
        $campaign = $this->start();
        $service = $this->service();

        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue($service->advance($campaign->refresh()));
        }

        $generations = $campaign->run->generations()->get();
        $this->assertSame([1, 2, 3], $generations->pluck('number')->all());
        $this->assertSame([$this->pool[0]->id, $this->pool[1]->id, $this->pool[1]->id], $generations->pluck('track_id')->all());
        $this->assertSame([280, 10, 10], $generations->map(fn (Generation $generation) => count($generation->genomes))->all());

        // While it trains, the history is read from what is saved so far.
        $history = $service->history($campaign);
        $this->assertSame([1, 2, 3], array_column($history, 'number'));
        $this->assertSame([1, 2, 2], array_column($history, 'phase'));
        $this->assertSame([280, 10, 10], array_column($history, 'cars'));
        $this->assertSame(array_slice($campaign->toPlan()->schedule(), 0, 3), array_column($history, 'strength'));
        $this->assertNull($campaign->refresh()->history);
    }

    public function test_the_job_trains_every_generation_tests_the_cars_and_closes_the_campaign(): void
    {
        $campaign = $this->trained();
        $plan = $campaign->toPlan();

        $this->assertTrue($campaign->isFinished());
        $this->assertNotNull($campaign->finished_at);
        $this->assertFalse($this->service()->advance($campaign));

        // One history row per generation, on the track and with the cars its phase names.
        $this->assertCount(Plan::GENERATIONS, $campaign->history);
        $this->assertSame(range(1, Plan::GENERATIONS), array_column($campaign->history, 'number'));
        foreach ($campaign->history as $row) {
            $phase = $plan->phaseOf($row['number']);
            $this->assertSame($phase['track_id'], $row['track_id']);
            $this->assertSame($phase['cars'], $row['cars']);
            $this->assertGreaterThanOrEqual(0.0, $row['progress']);
            $this->assertLessThanOrEqual(1.0, $row['progress']);
            $this->assertLessThanOrEqual($phase['cars'], $row['finished']);
        }
        $this->assertSame($plan->schedule(), array_column($campaign->history, 'strength'));

        // Only the moments of the timeline are kept: start, middle and end of every phase.
        $this->assertSame([1, 2, 30, 59, 60], $campaign->run->generations()->pluck('number')->all());
        $this->assertSame(Plan::GENERATIONS, $campaign->run->lastGenerationNumber());
        $this->assertFalse($campaign->run->isTraining());
    }

    public function test_the_final_test_drives_the_best_cars_on_tracks_they_never_trained_on(): void
    {
        $campaign = $this->trained();
        $exam = $campaign->exam;
        $trained = $campaign->toPlan()->trackIds();

        // The best car first, then the cars of the best quarter farthest from those picked.
        $final = $campaign->run->generations()->where('number', Plan::GENERATIONS)->first();
        $fitness = $final->fitness;
        arsort($fitness);
        $pool = array_slice(array_keys($fitness), 0, max(CampaignService::TEST_CARS, (int) round(count($fitness) * CampaignService::EXAM_POOL)), true);
        $indexes = array_column($exam['cars'], 'index');
        $this->assertCount(CampaignService::TEST_CARS, array_unique($indexes));
        $this->assertSame(max($final->fitness), $exam['cars'][0]['fitness']);
        $this->assertSame([], array_diff($indexes, $pool));
        $distance = fn (int $a, int $b) => array_sum(array_map(fn ($x, $y) => ($x - $y) ** 2, $final->genomes[$a], $final->genomes[$b]));
        $farthest = max(array_map(fn (int $car) => $distance($car, $indexes[0]), $pool));
        $this->assertSame($farthest, $distance($indexes[1], $indexes[0]));
        foreach ($exam['cars'] as $car) {
            $this->assertSame($final->fitness[$car['index']], $car['fitness']);
        }

        $train = array_values(array_filter($exam['tracks'], fn (array $track) => $track['role'] === 'train'));
        $test = array_values(array_filter($exam['tracks'], fn (array $track) => $track['role'] === 'test'));

        // The training tracks in plan order, then two unseen pool tracks and the exam track last.
        $this->assertSame($trained, array_column($train, 'track_id'));
        $this->assertCount(CampaignService::TEST_DRAWS + 1, $test);
        $this->assertSame([], array_intersect(array_column($test, 'track_id'), $trained));
        $this->assertSame($this->exam->id, $test[2]['track_id']);
        $unseen = [$this->pool[3]->id, $this->pool[4]->id];
        $this->assertSame($unseen, array_column(array_slice($test, 0, 2), 'track_id'));
        $this->assertSame(array_map(fn (int $id) => Track::query()->whereKey($id)->value('name'), array_column($exam['tracks'], 'track_id')), array_column($exam['tracks'], 'name'));

        foreach ($exam['tracks'] as $track) {
            $this->assertCount(CampaignService::TEST_CARS, $track['drives']);
            $this->assertSame(Track::find($track['track_id'])->maxSteps() * CampaignService::STEP_FACTOR, $track['max_steps']);
            foreach ($track['drives'] as $drive) {
                $this->assertContains($drive['outcome'], ['finished', 'crashed', 'timeout', 'stalled']);
                $this->assertSame($drive['outcome'] === 'finished', $drive['progress'] === 1.0);
                $this->assertLessThanOrEqual($track['max_steps'], $drive['steps']);
            }
        }

        // The numbers on top are the drives counted.
        foreach (['train' => $train, 'test' => $test] as $role => $tracks) {
            $drives = array_merge(...array_column($tracks, 'drives'));
            $clean = count(array_filter($drives, fn (array $drive) => $drive['outcome'] === 'finished'));
            $this->assertSame($clean, $exam[$role]['clean']);
            $this->assertSame(9, $exam[$role]['drives']);
            $this->assertGreaterThan(0, $clean);
            $this->assertSame(round($clean / 9, 4), $exam[$role]['rate']);
            $this->assertSame(round(array_sum(array_column($drives, 'progress')) / 9, 4), $exam[$role]['progress']);
        }
        $this->assertSame($exam['test']['clean'], $campaign->clean);
        $this->assertSame($exam['test']['progress'], $campaign->test_progress);
        $this->assertSame(CampaignService::verdict($exam['train']['rate'], $exam['test']['rate']), $exam['verdict']);

        // Cars that learned the long corridors also drive most of the shorter ones they never saw.
        $this->assertSame(7, $exam['test']['clean']);
        $this->assertSame('generalized', $exam['verdict']);
    }

    public function test_later_phases_keep_driving_the_tracks_of_the_earlier_ones(): void
    {
        $campaign = $this->trained();
        $run = $campaign->run;
        $drive = fn (Track $track, array $genome) => (new Simulation(
            $track->grid(), $track->start_x, $track->start_y, $track->start_angle,
            $run->hidden_size, $track->simConfig(), $run->activation, $run->scoring,
        ))->run([$genome])[0]['fitness'];

        // A car's fitness is its drive on the phase's track plus a drive on every earlier phase track.
        foreach ([1 => [0], 2 => [1, 0], Plan::GENERATIONS => [2, 0, 1]] as $number => $tracks) {
            $generation = $run->generations()->where('number', $number)->firstOrFail();
            $this->assertSame($this->pool[$tracks[0]]->id, $generation->track_id);
            $expected = array_sum(array_map(fn (int $i) => $drive($this->pool[$i], $generation->genomes[0]), $tracks));
            $this->assertEquals($expected, $generation->fitness[0], "generation {$number}");
        }
    }

    public function test_a_slow_car_passes_the_test_when_it_reaches_the_finish(): void
    {
        // On the exam track a drive normally ends after 20 steps, too few for its 32 cells.
        $this->exam->update(['max_steps' => 20]);

        $campaign = $this->trained();
        $track = collect($campaign->exam['tracks'])->firstWhere('track_id', $this->exam->id);

        $this->assertSame(80, $track['max_steps']);
        foreach ($track['drives'] as $drive) {
            $this->assertSame('finished', $drive['outcome']);
            $this->assertGreaterThan(20, $drive['steps']);
        }
    }

    public function test_a_car_that_does_not_reach_the_finish_fails_the_test(): void
    {
        // Even four times this limit is too short for any car: they need over 40 steps for 32 cells.
        $this->exam->update(['max_steps' => 5]);

        $campaign = $this->trained();
        $track = collect($campaign->exam['tracks'])->firstWhere('track_id', $this->exam->id);

        foreach ($track['drives'] as $drive) {
            $this->assertSame('timeout', $drive['outcome']);
            $this->assertSame(20, $drive['steps']);
            $this->assertLessThan(1.0, $drive['progress']);
        }
        // The other two test tracks keep their clean drives.
        $this->assertSame(4, $campaign->clean);
    }

    public function test_a_car_that_leaves_the_road_fails_the_test(): void
    {
        // Straight on from the start is grass after 12 cells. A car that only ever
        // drove straight corridors keeps going and leaves the road.
        $this->exam->update([
            'width' => 24,
            'height' => 1,
            'cells' => str_repeat('#', 12).str_repeat('.', 12),
        ]);

        $campaign = $this->trained();
        $track = collect($campaign->exam['tracks'])->firstWhere('track_id', $this->exam->id);

        foreach ($track['drives'] as $drive) {
            $this->assertSame('crashed', $drive['outcome']);
            $this->assertLessThan(1.0, $drive['progress']);
        }
        $this->assertSame(4, $campaign->clean);
        $this->assertSame(0.4444, $campaign->exam['test']['rate']);
    }

    public function test_the_test_drives_can_be_watched_again(): void
    {
        $campaign = $this->trained();
        $service = $this->service();

        foreach ($campaign->exam['tracks'] as $track) {
            $replay = $service->examReplay($campaign, Track::query()->whereKey($track['track_id'])->first());

            $this->assertSame($track['track_id'], $replay['track_id']);
            $this->assertCount(CampaignService::TEST_CARS, $replay['cars']);
            foreach ($replay['cars'] as $index => $car) {
                // The same cars drive the same way as in the test.
                $this->assertSame($track['drives'][$index]['outcome'], $car['outcome']);
                $this->assertSame($track['drives'][$index]['steps'], $car['steps']);
                $this->assertSame($track['drives'][$index]['progress'], $car['progress']);
                $this->assertGreaterThan(1, count($car['path']));
                $this->assertCount(3, $car['path'][0]);
            }
        }
    }

    public function test_the_replay_carries_the_brains_of_the_cars(): void
    {
        $campaign = $this->trained();
        $service = $this->service();
        $track = Track::query()->whereKey($campaign->exam['tracks'][0]['track_id'])->first();

        $replay = $service->examReplay($campaign, $track);

        // One brain per car, in the same order, with one output row per path point.
        $this->assertCount(CampaignService::TEST_CARS, $replay['brains']);
        $this->assertCount(count($replay['cars'][0]['path']), $replay['brains'][0]['trace']);
        foreach ($replay['brains'] as $brain) {
            $this->assertSame(Plan::HIDDEN, $brain['hidden']);
            // Inputs, hidden values, outputs and the pedal.
            $this->assertCount((int) config('neuro.inputs') + Plan::HIDDEN + (int) config('neuro.outputs') + 1, $brain['trace'][0]);
        }
    }

    public function test_a_track_outside_the_test_has_no_replay(): void
    {
        $campaign = $this->trained();
        $other = $this->makeTrack('Jinde', 20, $this->player);

        $this->expectException(ValidationException::class);

        $this->service()->examReplay($campaign, $other);
    }

    public function test_a_finished_campaign_makes_room_for_the_next_one(): void
    {
        $this->trained();

        $next = $this->start();

        $this->assertTrue($next->isTraining());
        $this->assertSame(2, Campaign::where('user_id', $this->player->id)->count());
    }

    public function test_a_broken_job_marks_the_campaign_failed_and_frees_the_player(): void
    {
        $campaign = $this->start();
        $this->service()->advance($campaign);

        (new TrainCampaignJob($campaign->id))->failed(new RuntimeException('boom'));

        $campaign->refresh();
        $this->assertSame(Campaign::FAILED, $campaign->status);
        $this->assertFalse($campaign->run->isTraining());
        $this->assertSame(1, $campaign->run->target_generation);
        $this->assertTrue($this->start()->isTraining());
    }

    public function test_a_campaign_whose_job_cannot_be_queued_does_not_block_the_next_one(): void
    {
        // A queue that throws when the training job is pushed.
        $factory = Mockery::mock(Factory::class);
        $queue = Mockery::mock(QueueContract::class);
        $queue->shouldReceive('push')->andThrow(new RuntimeException('queue down'));
        $factory->shouldReceive('connection')->andReturn($queue);
        Queue::swap($factory);

        try {
            $this->service()->start($this->player, $this->plan());
            $this->fail('A start whose job cannot be queued must throw.');
        } catch (RuntimeException $exception) {
            $this->assertSame('queue down', $exception->getMessage());
        }

        // The campaign was created, but its job could not be queued, so it is failed.
        $newest = Campaign::where('user_id', $this->player->id)->orderByDesc('id')->first();
        $this->assertNotNull($newest);
        $this->assertSame(Campaign::FAILED, $newest->status);
        $this->assertFalse($newest->run->isTraining());

        // A working queue lets the player start another campaign.
        Queue::fake();

        $next = $this->service()->start($this->player, $this->plan());
        $this->assertTrue($next->isTraining());
        Queue::assertPushed(TrainCampaignJob::class, fn (TrainCampaignJob $job) => $job->campaignId === $next->id);
    }

    public function test_a_job_for_a_deleted_or_closed_campaign_does_nothing(): void
    {
        $campaign = $this->trained();
        $generations = Generation::count();

        (new TrainCampaignJob($campaign->id))->handle($this->service());
        (new TrainCampaignJob($campaign->id))->failed(null);
        (new TrainCampaignJob(999_999))->handle($this->service());

        $this->assertSame($generations, Generation::count());
        $this->assertTrue($campaign->refresh()->isFinished());
    }

    public function test_deleting_the_run_deletes_the_campaign(): void
    {
        $campaign = $this->start();

        $campaign->run->delete();

        $this->assertSame(0, Campaign::count());
    }

    public function test_nobody_trains_or_edits_a_campaign_s_run_by_hand(): void
    {
        $campaign = $this->start();
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();

        $this->assertFalse($this->player->can('update', $campaign->run));
        $this->assertFalse($admin->can('update', $campaign->run));
        $this->assertTrue($this->player->can('view', $campaign->run));

        $this->actingAs($this->player)->postJson("/runs/{$campaign->run->id}/train", ['count' => 1])->assertForbidden();
    }

    public function test_the_standings_show_every_player_s_best_campaign(): void
    {
        $rival = User::factory()->create();
        $third = User::factory()->create();
        $this->closed($this->player, clean: 5, progress: 0.6);
        $best = $this->closed($this->player, clean: 7, progress: 0.8);
        $rivalBest = $this->closed($rival, clean: 7, progress: 0.9);
        $this->closed($rival, clean: 2, progress: 0.99);
        $thirdBest = $this->closed($third, clean: 0, progress: 0.3);
        $this->start(player: User::factory()->create());

        $standings = $this->service()->standings();

        $this->assertSame([$rivalBest->id, $best->id, $thirdBest->id], $standings->pluck('id')->all());
        $this->assertSame($rival->name, $standings[0]->user->name);
        $this->assertCount(1, $this->service()->standings(1));
    }

    /** A finished campaign with a given result, without training it. */
    private function closed(User $player, int $clean, float $progress): Campaign
    {
        $campaign = $this->start(player: $player);
        $campaign->status = Campaign::FINISHED;
        $campaign->clean = $clean;
        $campaign->test_progress = $progress;
        $campaign->finished_at = now();
        $campaign->save();

        return $campaign;
    }

    #[DataProvider('verdicts')]
    public function test_the_verdict_reads_the_gap_between_training_and_test_tracks(float $train, float $test, string $verdict): void
    {
        $this->assertSame($verdict, CampaignService::verdict($train, $test));
    }

    public static function verdicts(): array
    {
        return [
            'drives everywhere' => [1.0, 1.0, 'generalized'],
            'most of the test' => [0.8889, 0.7778, 'generalized'],
            'better on the test than at home' => [0.3333, 0.7778, 'generalized'],
            'only its own tracks' => [1.0, 0.3333, 'overfit'],
            'a clear gap' => [1.0, 0.4444, 'overfit'],
            'all at home, two thirds away' => [1.0, 0.6667, 'partial'],
            'a gap but over half away' => [0.8889, 0.5556, 'partial'],
            'learned nothing' => [0.0, 0.0, 'underfit'],
            'half of its own tracks' => [0.5556, 0.4444, 'underfit'],
            'a small gap' => [0.8889, 0.6667, 'partial'],
            'weak on both' => [0.6667, 0.5556, 'partial'],
        ];
    }
}
