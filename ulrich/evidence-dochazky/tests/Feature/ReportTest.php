<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/reports')->assertRedirect('/login');
    }

    public function test_report_sums_finished_shifts_of_the_chosen_month(): void
    {
        $employee = Employee::factory()->create();
        $shifts = [
            ['2026-01-05 08:00', '2026-01-05 16:30'], // 8:30
            ['2026-01-31 22:00', '2026-02-01 06:15'], // 8:15, belongs to January
            ['2026-01-20 08:00', null],               // not finished
            ['2025-12-31 08:00', '2025-12-31 16:00'], // previous month
            ['2026-02-01 00:00', '2026-02-01 08:00'], // next month
        ];
        foreach ($shifts as [$checkIn, $checkOut]) {
            Attendance::factory()->for($employee)->create(['check_in' => $checkIn, 'check_out' => $checkOut]);
        }

        $this->actingAs($employee->user)->get('/reports?month=2026-01')
            ->assertOk()
            ->assertSee('16:45')
            ->assertViewHas('rows', fn ($rows) => $rows->first()['shifts'] === 2 && $rows->first()['minutes'] === 1005);
    }

    public function test_report_shows_only_own_employees(): void
    {
        $employee = Employee::factory()->create(['last_name' => 'Vlastní']);
        Employee::factory()->create(['last_name' => 'Cizí']);

        $this->actingAs($employee->user)->get('/reports')->assertSee('Vlastní')->assertDontSee('Cizí');
    }

    public function test_invalid_month_is_rejected(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee->user)->get('/reports?month=abc')->assertSessionHasErrors('month');
    }
}
