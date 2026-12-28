<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Demo admin, the password is "password" (see UserFactory).
        $admin = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // Demo employees managed by the demo admin.
        $admin->employees()->createMany([
            ['first_name' => 'Jan', 'last_name' => 'Novák', 'pin' => '1234', 'active' => true],
            ['first_name' => 'Eva', 'last_name' => 'Svobodová', 'pin' => '2345', 'active' => true],
            ['first_name' => 'Petr', 'last_name' => 'Dvořák', 'pin' => '3456', 'active' => true],
            ['first_name' => 'Lucie', 'last_name' => 'Černá', 'pin' => '4567', 'active' => false],
        ]);

        // Finished shifts on the last 30 working days, then one employee at work now.
        $employees = $admin->employees()->where('active', true)->get();

        foreach ($employees as $employee) {
            for ($i = 1; $i <= 30; $i++) {
                $day = today()->subWeekdays($i);

                $employee->attendances()->create([
                    'check_in' => $day->copy()->setTime(8, rand(0, 15)),
                    'check_out' => $day->copy()->setTime(16, rand(15, 59)),
                ]);
            }
        }

        $employees->first()->attendances()->create(['check_in' => now()->subHour()]);
    }
}
