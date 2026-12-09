<?php

namespace Database\Seeders;

use App\Models\Spot;
use Illuminate\Database\Seeder;

class SpotSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $spots = [
            [
                'name' => 'Jizerská oblast tmavé oblohy',
                'latitude' => 50.8333000,
                'longitude' => 15.3167000,
                'bortle_scale' => 3,
                'elevation' => 860,
                'description' => 'První mezinárodní park tmavé oblohy na světě (na pomezí ČR a Polska). Vynikající podmínky pro pozorování Mléčné dráhy.',
                'is_verified' => true,
            ],
            [
                'name' => 'Manětínská oblast tmavé oblohy',
                'latitude' => 49.9917000,
                'longitude' => 13.1944000,
                'bortle_scale' => 3,
                'elevation' => 520,
                'description' => 'Oblast s velmi nízkou hustotou zalidnění na Plzeňsku. Minimální světelný smog z měst.',
                'is_verified' => true,
            ],
            [
                'name' => 'Beskydská oblast tmavé oblohy',
                'latitude' => 49.4667000,
                'longitude' => 18.5167000,
                'bortle_scale' => 3,
                'elevation' => 900,
                'description' => 'Horská oblast na česko-slovenské hranici. Výborná viditelnost zvířetníkového světla a meteorů.',
                'is_verified' => true,
            ],
            [
                'name' => 'Šumava – Březník u Modravy',
                'latitude' => 48.9733000,
                'longitude' => 13.4867000,
                'bortle_scale' => 2,
                'elevation' => 1100,
                'description' => 'Jedno z absolutně nejtemnějších míst v České republice s Bortle stupněm 2. Ideální pro astrofotografii.',
                'is_verified' => true,
            ],
            [
                'name' => 'Astronomický ústav AV ČR (Ondřejov)',
                'latitude' => 49.9142000,
                'longitude' => 14.7811000,
                'bortle_scale' => 4,
                'elevation' => 500,
                'description' => 'Historické centrum české astronomie s dvoumetrovým teleskopem. Mírný světelný vliv z Prahy.',
                'is_verified' => true,
            ],
        ];

        foreach ($spots as $spot) {
            Spot::create($spot);
        }
    }
}