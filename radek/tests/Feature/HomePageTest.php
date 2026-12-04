<?php

namespace Tests\Feature;

use App\Services\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_loads_for_a_guest_with_the_demo(): void
    {
        $this->get('/')->assertOk()->assertSee('Auta, která se učí jezdit')->assertSee('id="demo-data"', false);
    }

    public function test_demo_pretrained_car_finishes_and_random_cars_do_not(): void
    {
        $demo = app(DemoService::class)->build();

        $this->assertTrue($demo['cars'][$demo['best']]['finished']);
        $finishedRandom = array_filter(array_slice($demo['cars'], 1), fn ($car) => $car['finished']);
        $this->assertSame([], $finishedRandom, 'A random generation-1 car should not reach the finish in the demo.');
    }
}
