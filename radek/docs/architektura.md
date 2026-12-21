# Neuroauta – architektura

Podrobnější rozpis k [plan.md](plan.md). Plán říká, co se staví a kdy. Tady je, jak do sebe části zapadají, aby se v dalších PR nemuselo nic předělávat.

## Vrstvy

```
prohlížeč (Blade + JS)
      │  HTTP
      ▼
routes/web.php
      │
      ▼
Http/Controllers  ──►  Http/Requests (validace)
      │                Policies (kdo smí co)
      ▼
Models (Eloquent)  ◄──►  databáze SQLite
      │
      ▼
Neuro (čisté PHP: trať, síť, auto, simulace, evoluce)
```

Pravidlo, které držím celou dobu: složka `app/Neuro` nezná Laravel. Nepoužívá modely, databázi ani `request()`. Dostane pole a čísla, vrátí pole a čísla. Díky tomu:

- jde otestovat obyčejným PHPUnit testem bez databáze,
- u obhajoby se dá ukázat jako samostatný kus matematiky,
- controller zůstane krátký: načte model, předá data do `Neuro`, výsledek uloží.

Převod mezi modelem a `Neuro` dělá model sám, např. `Track::grid(): TrackGrid`.

## Složky

```
radek/
  app/
    Http/
      Controllers/
        Auth/RegisterController.php
        Auth/LoginController.php
        HomeController.php
        TrackController.php
        TrainingRunController.php
        TrainingController.php      (POST trénuj, GET přehrávka)
        RaceController.php          (GET závod proti přehrávce)
        AdminController.php
      Requests/
        TrackRequest.php
        StoreRunRequest.php
        TrainRequest.php
    Services/
      TrainingService.php, DemoService.php
    Models/
      User.php, Track.php, TrainingRun.php, Generation.php
    Policies/
      TrackPolicy.php, TrainingRunPolicy.php
    Neuro/
      TrackGrid.php
      NeuralNetwork.php
      Car.php
      Simulation.php
      Evolution.php
  config/neuro.php                   (konstanty fyziky a sítě)
  database/
    migrations/
    seeders/
      DatabaseSeeder.php
      PresetTrackSeeder.php
      PretrainedRunSeeder.php
    data/                            (4 tratě a 2 předtrénované genomy)
  public/
    css/app.css
    js/editor.js, replay.js, score-chart.js, race.js, race-physics.js
  resources/views/
    layouts/app.blade.php
    home.blade.php
    auth/, tracks/, runs/, admin/
  tests/
    Unit/Neuro/                      (bez databáze)
    Feature/                         (HTTP + databáze)
```

## Třídy v `app/Neuro`

Konkrétní rozhraní. Typy jsou jen pole a skaláry.

```php
final class TrackGrid
{
    public function __construct(int $width, int $height, string $cells);
    public function cellAt(int $x, int $y): string;          // mimo mřížku = tráva
    public function isDrivable(int $x, int $y): bool;        // silnice, bláto, led, most, cíl
    public function distanceToFinish(int $x, int $y): ?int;  // z BFS, null = nedosažitelné
    public function validate(int $startX, int $startY): array; // seznam chyb, prázdný = v pořádku
}

final class NeuralNetwork
{
    public function __construct(array $genome, int $inputs, int $hidden, int $outputs);
    public static function genomeLength(int $inputs, int $hidden, int $outputs): int;
    public function forward(array $inputs): array;           // 6 čísel -> 2 čísla v <-1, 1>
}

final class Car
{
    public float $x, $y, $angle, $speed;
    public bool $alive = true;
    public bool $finished = false;
    public function sensors(TrackGrid $grid): array;          // 5 vzdáleností 0..1 + rychlost
    public function step(float $steer, float $throttle, TrackGrid $grid): void;
}

final class Simulation
{
    public function __construct(TrackGrid $grid, int $startX, int $startY, float $startAngle, int $hidden);
    public function run(array $genomes, bool $recordPaths = false): array;
    // vrací pro každé auto: ['fitness' => float, 'finished' => bool, 'steps' => int, 'path' => [[x, y, uhel], ...]]
}

final class Evolution
{
    public function __construct(\Random\Randomizer $random, float $mutationRate, float $mutationStrength);
    public function randomGenome(int $length): array;
    public function nextGeneration(array $genomes, array $fitness): array;
    public function mutate(array $genome): array;
}
```

Konstanty (max. rychlost, zrychlení, úhel zatáčení, délka paprsku, max. kroků, povrchy) jsou v `config/neuro.php`. `Simulation` je dostane v konstruktoru přes jedno pole, takže v testech jde nastavit malá trať a málo kroků.

## Náhoda a determinismus

Celé učení musí jít zopakovat (N3). Proto žádné `rand()` ani `mt_rand()` s globálním stavem. Každý trénink má uložený `seed` a pro generaci číslo `n` se vytvoří:

```php
new \Random\Randomizer(new \Random\Engine\Mt19937($run->seed + $n));
```

Simulace sama náhodu nepoužívá vůbec. Náhoda je jen v `Evolution` (náhodné genomy, výběr, křížení, mutace). Normální rozdělení pro mutaci jde přes Box-Muller: ze dvou rovnoměrných čísel `u1, u2` z (0, 1) je `sqrt(-2 ln u1) · cos(2π u2)`. Příklad: `u1 = 0.5, u2 = 0.25` → `cos(π/2) = 0` → mutace 0.

## Formáty dat

### Trať (`tracks.cells`)

Řetězec délky `width × height`, řádek po řádku. Políčko `(x, y)` je znak na indexu `y · width + x`.

```
.  tráva    #  silnice   m  bláto   i  led
w  voda     b  most      F  cíl
```

Trať 4 × 2 `"..##" + "#F.."` je `"..###F.."`. Políčko (1, 1) je index `1·4 + 1 = 5` → `F`.

### Genom (`generations.genomes`)

JSON pole polí, jedno pole na auto, délka podle `NeuralNetwork::genomeLength`. Pořadí vah: nejdřív váhy vstup → skrytá vrstva po neuronech, pak jejich biasy, pak váhy skrytá → výstup, pak biasy výstupu. Čísla se ukládají v plné přesnosti. Zaokrouhlený genom jede trochu jinou trasu, takže by přehrávka neodpovídala uloženému skóre (zachytil to test předtrénovaného modelu).

### Přehrávka (odpověď `GET /runs/{run}/generations/{n}/replay`)

```json
{
  "generation": 12,
  "best": 3,
  "cars": [
    { "fitness": 412.5, "finished": false, "path": [[12.0, 40.5, 1.57], ...] }
  ]
}
```

Trasa se ukládá každý 2. krok. Přehrávka se nikam neukládá, server ji vždy znovu spočítá z genomů (simulace je deterministická).

## Průběh tlačítka „Trénuj N generací“

1. `POST /runs/{run}/train` s `count` (1–100). `TrainRequest` zkontroluje rozsah, `TrainingRunPolicy` zkontroluje, že trénink patří přihlášenému. `TrainingService::request()` zvýší `target_generation` a do fronty jde `TrainRunJob`; požadavek hned skončí s 202.
2. `TrainRunJob` v queue workeru volá `TrainingService::train($run, 1)`, dokud poslední generace nedosáhne cíle. Každá generace je vlastní transakce, takže stránka přes `GET /runs/{run}/progress` vidí průběh a `POST /runs/{run}/stop` zabere po aktuální generaci.
3. `TrainingService` načte poslední generaci. Když žádná není, vytvoří první: náhodné genomy, nebo kopie rodičovského genomu při přenosu.
4. Pro každou generaci: `Simulation::run()` dá skóre, `Evolution::nextGeneration()` dá nové genomy, uloží se řádek do `generations`.
5. Poslední generace se načte po získání zámku. Worker běží jeden, takže úlohy jdou po sobě a dvě nikdy netrénují stejný trénink naráz. SQLite běží v režimu WAL, aby stránka mohla číst průběh, zatímco worker zapisuje. Když úloha spadne, `failed()` sníží cíl na poslední generaci a stránka přestane čekat.
6. Když úloha doběhne, JS zavolá přehrávku poslední generace.

## Práva

| Akce | Kdo |
|------|-----|
| Zobrazit veřejnou trať, žebříček | kdokoli |
| Zobrazit soukromou trať | majitel, admin |
| Upravit / smazat trať | majitel, admin. Předpřipravenou jen admin. |
| Založit trénink | přihlášený, na vlastní nebo veřejné trati |
| Zobrazit, trénovat a závodit proti tréninku | majitel, admin |
| Smazat trénink, `/admin/*` | admin (middleware `can:administer`) |

Práva k jednotlivým záznamům řeší policies. Správa používá gate `administer`. Při změně role nebo smazání účtu se v transakci znovu ověří oprávnění správce. Správce nemůže změnit vlastní roli ani smazat vlastní účet.

## Závod proti AI

`GET /runs/{run}/race` nejdřív ověří přístup k tréninku. Server vybere generaci s nejvyšším skóre a spočítá přehrávku jediného soupeře. Prohlížeč dostane jen trať, přehrávku a fyzikální konstanty. Klávesnicový vůz používá stejná pravidla povrchů a zrychlení. Oba vozy se posouvají po simulačních krocích. Výsledek závodu se neposílá na server.

## Testy

| Co | Typ | Příklad |
|----|-----|---------|
| `TrackGrid` | unit | BFS na malé trati dá správné vzdálenosti; trať bez cesty do cíle neprojde |
| `NeuralNetwork` | unit | ručně spočítaný výstup pro známé váhy; délka genomu pro 6-6-2 je 56 |
| `Evolution` | unit | mutace s `p = 0` nic nemění; elita přejde beze změny; stejný seed = stejný výsledek |
| `Car`, `Simulation` | unit | auto na rovné silnici jede dopředu; auto proti zdi skončí; stejné váhy = stejné skóre |
| Přihlášení | feature | registrace, špatné heslo, odhlášení |
| Práva | feature | cizí trať nejde upravit (403), admin může |
| Trénink | feature | `POST train` přidá N generací |

## Na co si dát pozor

- Rychlost: simulace je nejpomalejší část. Měřím ji testem na trati 160 × 100 už v PR 4, ne až na konci.
- Velikost těla požadavku: trať má 16 000 znaků, to se do POST vejde bez problémů.
- Fyzika hráče v `race-physics.js` používá konstanty z `config/neuro.php`. Test `node --test tests/Browser/race-physics.test.mjs` porovnává pohyb auta v PHP a v JS pro stejné vstupy.
