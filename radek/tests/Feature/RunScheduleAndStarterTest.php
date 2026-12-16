<?php

namespace Tests\Feature;

use App\Campaign\MysteryBrains;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Neuro\NeuralNetwork;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * The two things a campaign fixes on its run: the learning curve written out as a list of
 * mutation strengths, and the mystery brain the first generation is built from.
 */
class RunScheduleAndStarterTest extends TestCase
{
    use RefreshDatabase;

    private function makeRun(array $overrides = []): TrainingRun
    {
        $owner = User::factory()->create();
        $track = new Track([
            'name' => 'Koridor',
            'is_public' => false,
            'width' => 20,
            'height' => 1,
            'cells' => str_repeat('#', 19).'F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ]);
        $track->user()->associate($owner);
        $track->save();

        $run = new TrainingRun($overrides + [
            'track_id' => $track->id,
            'population_size' => 8,
            'hidden_size' => 4,
            'mutation_rate' => 0.2,
            'mutation_strength' => 0.5,
            'seed' => 7,
        ]);
        $run->user()->associate($owner);
        $run->save();

        return $run;
    }

    /** @return list<list<float>> the genomes of the run's generation $number after training up to it */
    private function genomes(TrainingRun $run, int $number): array
    {
        $generations = app(TrainingService::class)->train($run, $number);

        return $generations[$number - 1]->genomes;
    }

    public function test_a_schedule_names_the_mutation_strength_of_every_generation(): void
    {
        // The schedule says 0.1 for generation 2, whatever the run's own strength is.
        $scheduled = $this->genomes($this->makeRun(['mutation_strength' => 0.9, 'mutation_schedule' => [0.9, 0.1]]), 2);
        $gentle = $this->genomes($this->makeRun(['mutation_strength' => 0.1]), 2);
        $wild = $this->genomes($this->makeRun(['mutation_strength' => 0.9]), 2);

        $this->assertSame($gentle, $scheduled);
        $this->assertNotSame($wild, $scheduled);
    }

    public function test_a_whole_number_in_the_schedule_is_still_a_strength(): void
    {
        // 1.0 is stored as "1" in JSON and comes back as an int.
        $run = $this->makeRun(['mutation_schedule' => [1.0, 1.0]]);

        $this->assertSame($this->genomes($this->makeRun(['mutation_strength' => 1.0]), 2), $this->genomes($run, 2));
    }

    public function test_generations_past_the_end_of_the_schedule_use_the_run_s_own_strength(): void
    {
        $scheduled = $this->genomes($this->makeRun(['mutation_strength' => 0.1, 'mutation_schedule' => [0.1, 0.1]]), 3);
        $plain = $this->genomes($this->makeRun(['mutation_strength' => 0.1]), 3);

        $this->assertSame($plain, $scheduled);
    }

    public function test_the_mystery_brains_are_three_networks_of_the_same_shape(): void
    {
        $length = NeuralNetwork::genomeLength(config('neuro.inputs'), MysteryBrains::hidden(), config('neuro.outputs'));

        $this->assertSame(['brain_1', 'brain_2', 'brain_3'], MysteryBrains::keys());
        foreach (MysteryBrains::keys() as $key) {
            $this->assertCount($length, MysteryBrains::genome($key));
            $this->assertContainsOnlyFloat(MysteryBrains::genome($key));
        }
        $this->assertNotSame(MysteryBrains::genome('brain_1'), MysteryBrains::genome('brain_2'));
    }

    public function test_an_unknown_mystery_brain_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MysteryBrains::genome('brain_9');
    }

    public function test_a_run_with_a_starter_begins_from_that_brain_and_its_mutated_copies(): void
    {
        $run = $this->makeRun(['hidden_size' => MysteryBrains::hidden(), 'starter' => 'brain_2']);

        $first = $this->genomes($run, 1);

        $this->assertCount(8, $first);
        $this->assertSame(MysteryBrains::genome('brain_2'), $first[0]);
        foreach (array_slice($first, 1) as $copy) {
            $this->assertNotSame($first[0], $copy);
            // A copy keeps most of the brain: only about a fifth of the weights are mutated.
            $kept = count(array_intersect_assoc($first[0], $copy));
            $this->assertGreaterThan(count($copy) / 2, $kept);
        }
    }

    public function test_a_starter_does_not_fit_a_run_with_another_hidden_layer(): void
    {
        $run = $this->makeRun(['hidden_size' => MysteryBrains::hidden() + 1, 'starter' => 'brain_1']);

        $this->expectException(InvalidArgumentException::class);

        app(TrainingService::class)->train($run, 1);
    }
}
