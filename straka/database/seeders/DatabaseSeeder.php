<?php

namespace Database\Seeders;

use App\Models\Expense;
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
        // User::factory(10)->create();

        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $user->createDefaultCategories();

        // nahodne vydaje na testovani
        $categories = $user->categories()->whereNull('parent_id')->get();

        for ($i = 0; $i < 50; $i++) {
            $category = $categories->random();
            $subcategory = $category->children()->inRandomOrder()->first();

            Expense::create([
                'user_id' => $user->id,
                'category_id' => $category->id,
                'subcategory_id' => $subcategory ? $subcategory->id : null,
                'amount' => rand(20, 2000),
                'date' => now()->subDays(rand(0, 180)),
            ]);
        }
    }
}
