<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Valid form data, individual fields can be overridden.
     */
    private function formData(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Jan',
            'last_name' => 'Novák',
            'pin' => '0042',
            'active' => '1',
        ], $overrides);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/employees')->assertRedirect('/login');
    }

    public function test_admin_sees_only_own_employees(): void
    {
        $admin = User::factory()->create();
        Employee::factory()->for($admin)->create(['last_name' => 'Vlastní']);
        Employee::factory()->create(['last_name' => 'Cizí']);

        $this->actingAs($admin)->get('/employees')
            ->assertOk()
            ->assertSee('Vlastní')
            ->assertDontSee('Cizí');
    }

    public function test_admin_can_add_employee(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/employees/create')->assertOk();
        $this->actingAs($admin)->post('/employees', $this->formData())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/employees');

        // The PIN must keep its leading zeros.
        $this->assertDatabaseHas('employees', ['user_id' => $admin->id, 'last_name' => 'Novák', 'pin' => '0042']);
    }

    public function test_pin_must_have_four_digits(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['', '123', '12345', '12ab'] as $pin) {
            $this->post('/employees', $this->formData(['pin' => $pin]))->assertSessionHasErrors('pin');
        }

        $this->assertDatabaseCount('employees', 0);
    }

    public function test_pin_must_be_unique(): void
    {
        Employee::factory()->create(['pin' => '0042']);

        $this->actingAs(User::factory()->create())
            ->post('/employees', $this->formData())
            ->assertSessionHasErrors('pin');
    }

    public function test_admin_can_edit_employee_and_keep_the_pin(): void
    {
        $employee = Employee::factory()->create(['pin' => '0042']);

        $this->actingAs($employee->user)->get("/employees/{$employee->id}/edit")->assertOk()->assertSee('0042');
        $this->actingAs($employee->user)
            ->put("/employees/{$employee->id}", $this->formData(['first_name' => 'Karel', 'active' => '0']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/employees');

        $employee->refresh();
        $this->assertSame('Karel', $employee->first_name);
        $this->assertFalse($employee->active);
    }

    public function test_admin_can_delete_employee(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee->user)
            ->delete("/employees/{$employee->id}")
            ->assertRedirect('/employees');

        $this->assertModelMissing($employee);
    }

    public function test_admin_cannot_touch_employee_of_another_admin(): void
    {
        $employee = Employee::factory()->create(['first_name' => 'Původní']);
        $this->actingAs(User::factory()->create());

        $this->get("/employees/{$employee->id}/edit")->assertNotFound();
        $this->put("/employees/{$employee->id}", $this->formData())->assertNotFound();
        $this->delete("/employees/{$employee->id}")->assertNotFound();

        $this->assertSame('Původní', $employee->fresh()->first_name);
    }
}
