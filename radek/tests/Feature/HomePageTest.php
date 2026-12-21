<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_loads_for_a_guest_with_the_demo(): void
    {
        $this->get('/')->assertOk()->assertSee('kterou nikdy neviděla')->assertSee('id="demo-data"', false);
    }

    public function test_home_page_walks_through_the_campaign_in_three_steps(): void
    {
        $this->get('/')->assertOk()->assertSeeInOrder(['Jak na to', 'Naplánuj', 'Nech je trénovat', 'Test na neznámých tratích']);
    }

    public function test_a_guest_is_sent_to_sign_up_for_the_campaign(): void
    {
        $this->get('/')->assertOk()->assertSeeInOrder(['Hrát kampaň', route('login')]);
    }

    public function test_a_new_user_is_sent_straight_to_the_campaign(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertOk()
            ->assertSeeInOrder([route('campaign.page'), 'Hrát kampaň', route('tracks.index')])
            ->assertDontSee('Pokračovat v tréninku');
    }

    public function test_a_user_with_a_training_is_offered_to_go_on_with_it(): void
    {
        $user = User::factory()->create();
        $track = new Track(['name' => 'Koridor', 'width' => 20, 'height' => 1, 'cells' => str_repeat('#', 19).'F', 'start_x' => 0, 'start_y' => 0, 'start_angle' => 0.0]);
        $track->user()->associate($user);
        $track->save();
        $run = new TrainingRun(['track_id' => $track->id, 'population_size' => 8, 'hidden_size' => 4, 'mutation_rate' => 0.2, 'mutation_strength' => 0.5, 'seed' => 7, 'epochs' => 40]);
        $run->user()->associate($user);
        $run->save();

        $this->actingAs($user)->get('/')->assertOk()
            ->assertSeeInOrder(['Hrát kampaň', route('runs.show', $run), 'Pokračovat v tréninku na trati Koridor']);
    }

    public function test_unknown_address_shows_the_apps_own_error_page(): void
    {
        $this->get('/tahle-stranka-neni')
            ->assertNotFound()
            ->assertSee('Mimo trať')
            ->assertSee('Zpět na start');
    }

    public function test_demo_pretrained_car_finishes_and_random_cars_do_not(): void
    {
        $demo = app(DemoService::class)->build();

        $this->assertTrue($demo['cars'][$demo['best']]['finished']);
        $finishedRandom = array_filter(array_slice($demo['cars'], 1), fn ($car) => $car['finished']);
        $this->assertSame([], $finishedRandom, 'A random generation-1 car should not reach the finish in the demo.');
    }
}
