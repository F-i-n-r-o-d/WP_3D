<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\User;
use App\Neuro\NeuralNetwork;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackLeaderboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_circuits_rank_each_driver_by_their_fastest_finish(): void
    {
        $this->seed(DatabaseSeeder::class);
        $easy = Track::where('circuit', 'red-bull-ring')->firstOrFail();
        $medium = Track::where('circuit', 'zandvoort')->firstOrFail();
        [$first, $second, $third, $unfinished] = User::factory()->count(4)->create()->all();

        $this->record($easy, $first, 200, 150);
        $this->record($easy, $first, 120);
        $this->record($easy, $second, 120);
        $this->record($easy, $third, 140);
        $this->record($easy, $unfinished, null);
        $this->record($medium, $unfinished, 1);

        $response = $this->get(route('tracks.show', $easy))->assertOk();
        $rows = $response->viewData('leaderboard');

        $this->assertSame([$first->name, $second->name, $third->name], $rows->pluck('name')->all());
        $this->assertSame([120, 120, 140], $rows->pluck('best_time')->map(fn ($time) => (int) $time)->all());
        $response->assertSeeInOrder(['Žebříček trati', $first->name, $second->name, $third->name]);
        $response->assertDontSee('Moje tréninky')->assertDontSee('Trénink #');
    }

    private function record(Track $track, User $user, ?int ...$times): void
    {
        $run = $user->trainingRuns()->create([
            'track_id' => $track->id, 'population_size' => 10, 'hidden_size' => 4,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.5, 'seed' => 1,
        ]);

        // The track page drives the record lap again, so the genome must fit the network.
        $config = config('neuro');
        $genome = array_fill(0, NeuralNetwork::genomeLength($config['inputs'], 4, $config['outputs']), 0.0);

        foreach ($times as $index => $time) {
            $run->generations()->create([
                'number' => $index + 1, 'genomes' => [$genome], 'fitness' => [0],
                'best_fitness' => 0, 'avg_fitness' => 0, 'finished_count' => $time === null ? 0 : 1,
                'best_time' => $time,
            ]);
        }
    }
}
