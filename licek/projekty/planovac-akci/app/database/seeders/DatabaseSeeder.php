<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use App\Services\TokenService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Ukázková data. Všechny účty mají heslo „heslo123“ (jen pro lokální vývoj).
     */
    public function run(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@prijdu.test',
            'password' => 'heslo123',
        ]);
        $admin->forceFill(['role' => 'admin'])->save();

        $jirka = User::factory()->create(['name' => 'Jirka', 'email' => 'jirka@prijdu.test', 'password' => 'heslo123']);
        $petra = User::factory()->create(['name' => 'Petra', 'email' => 'petra@prijdu.test', 'password' => 'heslo123']);
        $tomas = User::factory()->create(['name' => 'Tomáš', 'email' => 'tomas@prijdu.test', 'password' => 'heslo123']);
        $others = User::factory(6)->create(['password' => 'heslo123']);

        // Každý dostane peněženku a uvítací bonus, stejně jako po běžné registraci.
        $tokens = app(TokenService::class);
        User::orderBy('id')->get()->each(fn (User $u) => $tokens->openWallet($u));

        $events = [
            [$jirka, 'Basket na Sokolce', 'Streetball 3 na 3, kdo má, vezme míč.', 'Hřiště Sokolka', 2, 6, 4, 10],
            [$petra, 'Deskovky v kavárně', 'Hrajeme Catan, Carcassonne a co kdo přinese.', 'Kavárna U Kostky', 4, 8, 3, 5],
            [$tomas, 'Výlet na Sněžku', 'Celodenní túra, sraz na nádraží v 7:00.', 'Nádraží, Pec pod Sněžkou', 9, 12, 5, 20],
            [$jirka, 'Fotbal 5 na 5', 'Umělka, pronájem je zaplacený.', 'Sportovní areál Jih', 6, 10, 10, 15],
            [$petra, 'Filmový večer', 'Promítání na zahradě, deky s sebou.', 'Zahrada u Petry', 3, 15, 4, 0],
        ];

        foreach ($events as [$author, $title, $description, $location, $inDays, $capacity, $min, $deposit]) {
            $event = $author->events()->create([
                'title' => $title,
                'description' => $description,
                'location' => $location,
                'starts_at' => now()->addDays($inDays)->setTime(17, 0),
                'ends_at' => now()->addDays($inDays)->setTime(20, 0),
                'deadline_at' => now()->addDays($inDays - 1)->setTime(20, 0),
                'capacity' => $capacity,
                'min_participants' => $min,
                'deposit' => $deposit,
            ]);

            $event->forceFill(['checkin_code' => Event::generateCheckinCode()])->save();

            // Pár náhodných přihlášek (nikdy ne autor, nikdy nad kapacitu).
            $pool = collect([$jirka, $petra, $tomas])->merge($others)->reject(fn ($u) => $u->is($author));
            foreach ($pool->random(min($capacity - 1, rand(1, 4))) as $participant) {
                $tokens->lockDeposit($participant, $event, $deposit);
                $event->participants()->attach($participant->id, ['deposit_locked' => $deposit]);
            }
        }
    }
}
