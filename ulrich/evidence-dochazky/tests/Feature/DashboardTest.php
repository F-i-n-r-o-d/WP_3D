<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_only_own_employees_who_are_at_work(): void
    {
        $admin = User::factory()->create();
        $atWork = Employee::factory()->for($admin)->create(['last_name' => 'Přítomný']);
        $gone = Employee::factory()->for($admin)->create(['last_name' => 'Odešlý']);
        $foreign = Employee::factory()->create(['last_name' => 'Cizí']);

        Attendance::factory()->for($atWork)->create(['check_out' => null]);
        Attendance::factory()->for($gone)->create();
        Attendance::factory()->for($foreign)->create(['check_out' => null]);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('Přítomný')
            ->assertDontSee('Odešlý')
            ->assertDontSee('Cizí');
    }
}
