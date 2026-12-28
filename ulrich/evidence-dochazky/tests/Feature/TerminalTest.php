<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TerminalTest extends TestCase
{
    use RefreshDatabase;

    public function test_terminal_is_public(): void
    {
        $this->get('/terminal')->assertOk();
    }

    public function test_employee_can_check_in(): void
    {
        $this->freezeSecond();
        $employee = Employee::factory()->create(['pin' => '0042']);

        $this->post('/terminal', ['pin' => '0042', 'action' => 'check_in'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $attendance = $employee->attendances()->sole();
        $this->assertTrue($attendance->check_in->equalTo(now()));
        $this->assertNull($attendance->check_out);
    }

    public function test_employee_can_check_out(): void
    {
        $this->freezeSecond();
        $attendance = Attendance::factory()->create(['check_in' => now()->subHours(8), 'check_out' => null]);

        $this->post('/terminal', ['pin' => $attendance->employee->pin, 'action' => 'check_out'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $this->assertTrue($attendance->refresh()->check_out->equalTo(now()));
    }

    public function test_employee_cannot_check_in_twice(): void
    {
        $attendance = Attendance::factory()->create(['check_out' => null]);

        $this->post('/terminal', ['pin' => $attendance->employee->pin, 'action' => 'check_in'])
            ->assertSessionHasErrors('pin');

        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_employee_cannot_check_out_without_check_in(): void
    {
        // A finished shift must not count as an open check-in.
        $attendance = Attendance::factory()->create();
        $checkOut = $attendance->check_out;

        $this->post('/terminal', ['pin' => $attendance->employee->pin, 'action' => 'check_out'])
            ->assertSessionHasErrors('pin');

        $this->assertDatabaseCount('attendances', 1);
        $this->assertTrue($attendance->refresh()->check_out->equalTo($checkOut));
    }

    public function test_employee_can_check_in_again_after_checking_out(): void
    {
        $attendance = Attendance::factory()->create();

        $this->post('/terminal', ['pin' => $attendance->employee->pin, 'action' => 'check_in'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('attendances', 2);
    }

    public function test_unknown_pin_and_inactive_employee_are_rejected(): void
    {
        Employee::factory()->create(['pin' => '0042', 'active' => false]);

        $this->post('/terminal', ['pin' => '0042', 'action' => 'check_in'])->assertSessionHasErrors('pin');
        $this->post('/terminal', ['pin' => '9999', 'action' => 'check_in'])->assertSessionHasErrors('pin');

        $this->assertDatabaseCount('attendances', 0);
    }
}
