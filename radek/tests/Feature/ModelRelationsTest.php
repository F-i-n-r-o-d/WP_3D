<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelRelationsTest extends TestCase
{
    use RefreshDatabase;

    private function makeTrack(User $user): Track
    {
        $track = new Track([
            'name' => 'Rovinka',
            'width' => 4,
            'height' => 1,
            'cells' => '###F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ]);
        $track->user()->associate($user);
        $track->save();

        return $track;
    }

    private function makeRun(User $user, Track $track): TrainingRun
    {
        $run = new TrainingRun([
            'track_id' => $track->id,
            'population_size' => 10,
            'hidden_size' => 6,
            'mutation_rate' => 0.1,
            'mutation_strength' => 0.3,
            'seed' => 42,
        ]);
        $run->user()->associate($user);
        $run->save();

        return $run;
    }

    public function test_track_turns_into_a_grid(): void
    {
        $track = $this->makeTrack(User::factory()->create());

        $this->assertSame(3, $track->grid()->distanceToFinish(0, 0));
        $this->assertFalse($track->isPreset());
    }

    public function test_latest_generation_is_the_highest_number(): void
    {
        $user = User::factory()->create();
        $run = $this->makeRun($user, $this->makeTrack($user));

        foreach ([1, 3, 2] as $number) {
            $run->generations()->create([
                'number' => $number,
                'genomes' => [[0.5, -0.25]],
                'best_fitness' => $number * 10,
                'avg_fitness' => $number,
                'finished_count' => 0,
            ]);
        }

        $this->assertSame(3, $run->latestGeneration->number);
        $this->assertSame([1, 2, 3], $run->generations->pluck('number')->all());
        $this->assertSame([[0.5, -0.25]], $run->latestGeneration->genomes);
    }

    public function test_deleting_a_user_deletes_their_tracks_runs_and_generations(): void
    {
        $user = User::factory()->create();
        $run = $this->makeRun($user, $this->makeTrack($user));
        $run->generations()->create([
            'number' => 1,
            'genomes' => [],
            'best_fitness' => 0,
            'avg_fitness' => 0,
            'finished_count' => 0,
        ]);

        $user->delete();

        $this->assertDatabaseCount('tracks', 0);
        $this->assertDatabaseCount('training_runs', 0);
        $this->assertDatabaseCount('generations', 0);
    }
}
