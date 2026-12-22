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
    }
}
