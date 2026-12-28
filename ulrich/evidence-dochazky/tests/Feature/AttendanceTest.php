<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/attendances')->assertRedirect('/login');
    }

    public function test_admin_sees_only_records_of_own_employees(): void
    {
        $own = Attendance::factory()->create(['check_in' => '2026-01-05 08:00', 'check_out' => '2026-01-05 16:30']);
        Attendance::factory()->create(['check_in' => '2026-01-06 09:11', 'check_out' => '2026-01-06 16:00']);

        $this->actingAs($own->employee->user)->get('/attendances')
            ->assertOk()
            ->assertSee('5. 1. 2026 08:00')
            ->assertSee('8:30')
            ->assertDontSee('6. 1. 2026 09:11');
    }

    public function test_records_can_be_filtered_by_employee_and_date(): void
    {
        $admin = User::factory()->create();
        $jan = Employee::factory()->for($admin)->create();
        $eva = Employee::factory()->for($admin)->create();
        $this->createShift($jan, '2026-01-05');
        $this->createShift($jan, '2026-01-10');
        $this->createShift($eva, '2026-01-07');
        $this->actingAs($admin);

        $this->get("/attendances?employee_id={$eva->id}")
            ->assertSee('7. 1. 2026')->assertDontSee('5. 1. 2026')->assertDontSee('10. 1. 2026');

        // Both limits include the given day.
        $this->get('/attendances?from=2026-01-05&to=2026-01-07')
            ->assertSee('5. 1. 2026')->assertSee('7. 1. 2026')->assertDontSee('10. 1. 2026');
    }

    public function test_date_range_must_be_in_order(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/attendances?from=2026-01-10&to=2026-01-05')
            ->assertSessionHasErrors('to');
    }

    public function test_records_are_paginated_and_links_keep_the_filter(): void
    {
        $employee = Employee::factory()->create();
        Attendance::factory()->count(16)->for($employee)->create();

        $this->actingAs($employee->user)->get("/attendances?employee_id={$employee->id}")
            ->assertViewHas('attendances', fn ($attendances) => $attendances->count() === 15 && $attendances->total() === 16)
            ->assertSee("employee_id={$employee->id}&amp;page=2", false);
    }

    public function test_admin_can_edit_record(): void
    {
        $attendance = Attendance::factory()->create();
        $this->actingAs($attendance->employee->user);

        $this->get("/attendances/{$attendance->id}/edit")->assertOk();
        $this->put("/attendances/{$attendance->id}", ['check_in' => '2026-01-05T08:00', 'check_out' => '2026-01-05T12:15'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/attendances');

        $this->assertSame(255, $attendance->refresh()->workedMinutes());
    }

    public function test_check_out_cannot_be_before_check_in(): void
    {
        $attendance = Attendance::factory()->create();

        $this->actingAs($attendance->employee->user)
            ->put("/attendances/{$attendance->id}", ['check_in' => '2026-01-05T08:00', 'check_out' => '2026-01-05T07:00'])
            ->assertSessionHasErrors('check_out');
    }

    public function test_times_cannot_be_in_the_future(): void
    {
        $attendance = Attendance::factory()->create();

        $this->actingAs($attendance->employee->user)
            ->put("/attendances/{$attendance->id}", [
                'check_in' => now()->addDay()->format('Y-m-d\TH:i'),
                'check_out' => now()->addDays(2)->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors(['check_in', 'check_out']);
    }

    public function test_employee_cannot_have_two_open_records(): void
    {
        $attendance = Attendance::factory()->create();
        Attendance::factory()->for($attendance->employee)->create(['check_out' => null]);

        $this->actingAs($attendance->employee->user)
            ->put("/attendances/{$attendance->id}", ['check_in' => '2026-01-05T08:00', 'check_out' => ''])
            ->assertSessionHasErrors('check_out');
    }

    public function test_admin_can_delete_record(): void
    {
        $attendance = Attendance::factory()->create();

        $this->actingAs($attendance->employee->user)
            ->delete("/attendances/{$attendance->id}")
            ->assertRedirect('/attendances');

        $this->assertModelMissing($attendance);
    }

    public function test_admin_cannot_touch_record_of_another_admin(): void
    {
        $attendance = Attendance::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->get("/attendances/{$attendance->id}/edit")->assertNotFound();
        $this->put("/attendances/{$attendance->id}", ['check_in' => '2026-01-05T08:00'])->assertNotFound();
        $this->delete("/attendances/{$attendance->id}")->assertNotFound();

        $this->assertModelExists($attendance);
    }

    private function createShift(Employee $employee, string $day): void
    {
        Attendance::factory()->for($employee)->create(['check_in' => "$day 08:00", 'check_out' => "$day 16:00"]);
    }
}
