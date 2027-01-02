<?php

namespace Database\Seeders;

use App\Models\Ski;
use Illuminate\Database\Seeder;

class SkiSeeder extends Seeder
{
    public function run(): void
    {
        $skis = [
            ['name' => 'Atomic Redster', 'type' => 'Sjezdové', 'length_cm' => 165],
            ['name' => 'Fischer Ranger', 'type' => 'All-mountain', 'length_cm' => 172],
            ['name' => 'Rossignol Experience', 'type' => 'Sjezdové', 'length_cm' => 160],
            ['name' => 'Head Supershape', 'type' => 'All-mountain', 'length_cm' => 170],
            ['name' => 'Nordica Dobermann', 'type' => 'Sjezdové', 'length_cm' => 175],
        ];

        foreach ($skis as $ski) {
            Ski::firstOrCreate($ski);
        }
    }
}
