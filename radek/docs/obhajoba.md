# Neuroauta – podklady k obhajobě

Podklad k obhajobě projektu do WP_3D. Požadavky jsou v [pozadavky.md](pozadavky.md), plán v [plan.md](plan.md), vrstvy v [architektura.md](architektura.md), naměřená čísla v [progress.md](progress.md).

## 1. Co aplikace dělá

Uživatel si nakreslí trať na mřížce 160 × 100 políček a založí na ní trénink. Server pustí populaci 10–50 aut, každé má vlastní malou neuronovou síť, a nechá je projet trať. Auta, která dojedou dál, se zkříží a zmutují a vznikne další generace. Po pár desítkách generací auta, která na začátku narazí do zdi hned po startu, dojedou do cíle. Celá fyzika, síť i evoluce běží v PHP, JavaScript jen kreslí trať a přehrává jízdy, které server spočítal. Přihlášený uživatel navíc závodí klávesnicí proti svému nejlepšímu autu a nejrychlejší časy se srovnávají v žebříčku předpřipravených tratí.

## 2. Cesta jednoho požadavku: `POST /runs/{id}/train`

1. Prohlížeč: `public/js/run.js` pošle `fetch(data.trainUrl, …)` s JSON `{"count": N}` a hlavičkou `X-CSRF-TOKEN` načtenou z `<meta name="csrf-token">`.
2. `routes/web.php` – route `runs.train` leží ve skupině `Route::middleware('auth')`. K ní patří web middleware Laravelu: session a kontrola CSRF.
3. Route model binding převede `{run}` na `TrainingRun` (`app/Models/TrainingRun.php`). Neexistující ID = 404 dřív, než se zavolá controller.
4. `App\Http\Requests\TrainRequest::authorize()` zavolá `$this->user()->can('update', $run)`, což je `TrainingRunPolicy::update()` (`app/Policies/TrainingRunPolicy.php`). Admin projde dřív přes `before()`.
5. `TrainRequest::rules()` zkontroluje `count` na celé číslo 1–100.
6. `TrainingController::train()` (`app/Http/Controllers/TrainingController.php`) zavolá `TrainingService::request($run, $count)`. Ta v transakci zvýší `training_runs.target_generation` (nejvýš na 1000) a controller zařadí do fronty `TrainRunJob`. Odpověď 202 s cílem odejde hned.
7. Queue worker (`php artisan queue:work`, spouští ho `composer dev`) pustí `TrainRunJob::handle()`. Ten opakuje `TrainingService::train($run, 1)`, dokud poslední generace nemá číslo cíle. Cíl čte pokaždé znovu, takže „Zastavit“ (`runs.stop` sníží cíl na poslední generaci) zabere po aktuální generaci. `train()` otevře `DB::transaction`, zamkne řádek tréninku přes `lockForUpdate()` a načte `latestGeneration()`.
8. Když generace neexistuje, sestaví první populaci `firstPopulation()`: náhodné genomy přes `Evolution::randomGenome()`, nebo při přenosu kopii nejlepšího auta rodiče a jeho mutace.
9. Pro každou další generaci zavolá `evolution($run, $number)->nextGeneration($genomy, $fitness)`. Semínko generátoru je `seed + číslo generace`, takže stejný trénink dá stejný výsledek.
10. `evaluate()` pustí `Simulation::run($genomes)`, ve kterém každé auto řídí `NeuralNetwork` přes `Car::sensors()` a `Car::step()`. Výsledek uloží jako řádek `Generation`: genomy, fitness každého auta, nejlepší a průměrné skóre, počet aut v cíli, nejlepší čas.
11. Prohlížeč se každých 800 ms ptá `GET /runs/{run}/progress?after=N` na generace novější než N a jestli úloha ještě běží. Když doběhne, vyžádá si `GET /runs/{run}/generations/{n}/replay`.
12. `TrainingController::replay()` ověří `Gate::authorize('view', $run)`, načte generaci a zavolá `TrainingService::replay()`. To znovu spočítá jízdy s `recordPaths: true` a vrátí JSON s `cars[].path`.
13. `public/js/replay.js::drawCars()` kreslí body trasy na canvas; `public/js/run.js` posouvá index v trase v `requestAnimationFrame`.

## 3. Jádro učení

### Senzory

`Car::sensors()` (`app/Neuro/Car.php`) vrhá 5 paprsků pod úhly −60°, −30°, 0°, 30° a 60° vůči směru jízdy. Paprsek jde po jednom políčku, nejvýš 20 políček (`sensor_range` v `config/neuro.php`), a skončí na prvním políčku, které není sjízdné – tráva, voda nebo mimo mřížku. Vzdálenost se dělí 20, takže vstup je 0,05 až 1. Šestý vstup je `rychlost / max_speed`.

### Síť

`NeuralNetwork::forward()`: 6 vstupů → skrytá vrstva o H neuronech s `tanh` → 2 výstupy s `tanh` (`config/neuro.php`: `inputs` 6, `outputs` 2). H je 4–10 podle nastavení tréninku. Aktivaci skryté vrstvy si trénink může zvolit (`NeuralNetwork::activate()`: tanh, ReLU, SiLU, sigmoid), výstupy mají vždy `tanh`, protože řízení potřebuje čísla od −1 do 1. Výstup 1 je zatáčení (−1 doleva, +1 doprava), výstup 2 je plyn (−1 brzdit, +1 zrychlovat). Genom je jedno ploché pole čísel v pořadí: váhy vstup → skrytá, biasy skryté, váhy skrytá → výstup, biasy výstupu. Délka je `6·H + H + 2·H + 2 = 9·H + 2`; pro H = 6 to je 56 čísel.

### Fitness

`Simulation::drive()` spočítá `fitness = vzdalenostStartu − nejmensiDosazenaVzdalenost`, kde vzdálenosti jsou počty kroků do cíle z BFS (`TrackGrid::distanceToFinish()`). Za dojetí do cíle se přičte `1000 + (1500 − počet kroků)`, takže rychlejší auto v cíli má víc. Auto končí nárazem, cílem, po 1500 krocích, nebo když se 150 kroků nepřiblížilo k cíli. To je výchozí skórovací funkce „vzdálenost a čas“. Trénink si může zvolit i „jen vzdálenost“ (bez bonusu za čas) nebo „průměrnou rychlost“ (`1000 · vzdálenost / kroky`), která schválně ukazuje špatně zvolené skóre: odmění i rychlý náraz.

### Výběr a mutace

`Evolution::nextGeneration()` seřadí auta podle skóre. 2 nejlepší přejdou beze změny (elitismus). Zbytek vzniká takto: dvakrát turnajový výbor (3 náhodná auta, vyhraje nejlepší fitness), z těch dvou rodičů křížení po jednotlivých vahách (každá váha padne na jednoho z rodičů), a pak mutace: každá váha se s pravděpodobností `mutation_rate` posune o `gaussian() · mutation_strength`. Normální rozdělení dělá Box-Muller v `Evolution::gaussian()`.

To je výchozí recept (genetický algoritmus). Trénink si ho může změnit: počet elit, velikost turnaje, jednobodové křížení (začátek genomu po rodiči A, zbytek po rodiči B) a útlum mutace (síla se po každé generaci násobí číslem 0,9–1). Místo genetického algoritmu jde zvolit evoluční strategie (`Evolution::mutant()`: bez křížení, kopíruje a mutuje se nejlepší čtvrtina) nebo náhodné hledání (každá generace nová náhodná auta, jen elity zůstávají), které slouží jako laťka: učení ho má porazit.

### Více tratí a celkové skóre

Trénink má rozpočet epoch a uživatel volí, na které trati je utratí (`TrainingService::request()` přestěhuje trénink jen tehdy, když zrovna netrénuje a rozpočet ještě zbývá). Každá generace má `track_id`, kde trénovala. Po každé generaci projede její nejlepší auto všechny předpřipravené tratě (`TrainingService::scores()`). Body za trať počítá `Scoreboard::points()`: nedojelo = `50 · ujetá část`, dojelo = `50 + 50 · (1 − kroky / 1500)`. Celkové skóre je průměr přes předpřipravené tratě. Příklad: auto ujede 40 % trati → 20 bodů; auto v cíli za 450 kroků → 50 + 50 · 0,7 = 85 bodů.

### Příklad průchodu sítí (vymyšlené váhy, H = 1)

Vstupy (5 paprsků, rychlost): `0.9, 0.6, 1.0, 0.8, 0.7, 0.2`
Váhy skrytého neuronu: `0.5, -0.2, 0.1, 0.0, 0.3, -0.4`, bias `0.1`

Součet = 0.5·0.9 − 0.2·0.6 + 0.1·1.0 + 0.0·0.8 + 0.3·0.7 − 0.4·0.2 + 0.1
= 0.45 − 0.12 + 0.10 + 0.00 + 0.21 − 0.08 + 0.10 = 0.66
Skrytá hodnota = tanh(0.66) ≈ 0.578

Výstup zatáčení: váha `0.8`, bias `−0.1` → 0.8·0.578 − 0.1 = 0.363 → tanh(0.363) ≈ 0.348
Výstup plynu: váha `−0.5`, bias `0.3` → −0.5·0.578 + 0.3 = 0.011 → tanh(0.011) ≈ 0.011

V `Car::step()` to znamená `úhel += 0.348 · 0.08 ≈ 0.028 rad` (asi 1,6°) a `rychlost += 0.011 · 0.05 ≈ 0.0005` za krok.

## 4. Bezpečnost a oprávnění

| Věc | Kde a jak |
|-----|-----------|
| Přihlášení | `auth` middleware na všech akcích, které mění data (`routes/web.php`). Vlastní `LoginController` a `RegisterController`, bez Breeze. |
| CSRF | Web middleware Laravelu ověřuje token u každého POST/PUT/DELETE. JS posílá `X-CSRF-TOKEN` (`public/js/run.js`). |
| Brzdění přihlášení | `RateLimiter::for('login')` v `AppServiceProvider`: 5 pokusů za minutu na kombinaci e-mail + IP, aby se za jednou školní IP nezamkla celá třída. |
| Práva k trati | `TrackPolicy`: `view` = veřejná nebo vlastní, `update`/`delete` = jen vlastník, předpřipravené jen admin přes `before()`. |
| Práva k tréninku | `TrainingRunPolicy`: `view` a `update` jen vlastník, admin přes `before()`. |
| Validace trati | `TrackRequest` kontroluje velikost 160 × 100, abecedu `.#miwbF`, rozsah startu a úhlu; v `after()` pustí `TrackGrid::validate()` – musí existovat cíl, start musí být sjízdný a z BFS musí být cíl dosažitelný. Chyba se vrací česky a editor zůstane nakreslený. |
| Validace tréninku | `StoreRunRequest`: rozsahy z F12, `track_id` jen veřejná nebo vlastní trať, `parent_run_id` jen vlastní trénink nebo předtrénovaný model s aspoň jednou generací. Cizí soukromá trať a neexistující trať dají stejnou chybu, takže se nedá zjišťovat, co existuje. |
| Administrace | Gate `administer` (`AppServiceProvider`) a middleware `can:administer` na celé skupině `/admin`. Admin nesmí změnit vlastní roli ani smazat vlastní účet; transakce znovu ověří roli přes `lockForUpdate()`. |

## 5. Data

Čtyři tabulky (`database/migrations/`):

- `users` – jméno, e-mail (unique), hash hesla, `is_admin`.
- `tracks` – `user_id` (null u předpřipravených), název, `difficulty`, `is_public`, `width`, `height`, `cells` (text), `start_x`, `start_y`, `start_angle`.
- `training_runs` – `user_id` (null u předtrénovaného modelu), `track_id` (trať, na které auta právě stojí), `parent_run_id`, `population_size`, `hidden_size`, `mutation_rate`, `mutation_strength`, `seed`, a nastavení laboratoře: `activation`, `optimizer`, `crossover`, `scoring`, `elite_count`, `tournament_size`, `mutation_decay`, `epochs` (rozpočet).
- `generations` – `training_run_id`, `number`, `track_id` (kde generace trénovala; po smazání té trati null), `genomes` (JSON), `fitness` (JSON), `best_fitness`, `avg_fitness`, `finished_count`, `best_time`, `scores` (JSON, výsledek nejlepšího auta na každé trati tabulky), `score` (celkové skóre). Unikátní index na `(training_run_id, number)`.

Vztahy: `User hasMany Track, TrainingRun`. `Track hasMany TrainingRun`. `TrainingRun hasMany Generation`, `belongsTo TrainingRun` přes `parent_run_id`. Mazání jde kaskádou: smazání účtu smaže jeho tratě a tréninky, smazání tréninku smaže generace. Smazání trati smaže tréninky, které na ní stojí; generacím jiných tréninků, které na ní jen nějakou dobu trénovaly, se `track_id` vynuluje, aby jejich historie zůstala celá.

Proč jsou genomy JSON: populace i počet skrytých neuronů se mění podle tréninku, takže by tabulka aut potřebovala řádek na každé auto v každé generaci. Jeden JSON na generaci je jednodušší a odpovídá tomu, jak se s ním pracuje – `Evolution` dostane celé pole genomů a vrátí celé pole. Čísla se ukládají v plné přesnosti a `Generation::asJson()` přidává `JSON_PRESERVE_ZERO_FRACTION`; zaokrouhlený genom by jel jinou trasu a přehrávka by nesouhlasila se skóre.

## 6. Proč takhle

- **Simulace na serveru** – kdyby fyzika běžela v JS a PHP jen ukládalo, byl by Laravel jen skladiště; kdyby JS posílal každý krok, byl by to požadavek na každý frame.
- **`app/Neuro` nezná Laravel** – dostane pole a čísla, vrátí pole a čísla, takže jde testovat bez databáze a dá se u obhajoby ukázat jako samostatná matematika.
- **Deterministické semínko** – jízdy se nemusí ukládat, přehrávka se vždy znovu spočítá z uložených vah a vyjde stejně.
- **Vlastní síť a evoluce, žádná ML knihovna** – přesně to je náplň projektu; navíc každá třída zůstala krátká.
- **Evoluce místo backpropagace** – neexistuje „správné“ řízení, ze kterého by se dalo učit; odměna je jen to, jak daleko auto dojelo.
- **Bez Vite a npm** – JS a CSS jsou obyčejné soubory v `public/`, takže na školním PC stačí PHP a Composer.
- **SQLite** – jeden soubor, žádný server k instalaci, `composer setup` ho založí sám; dat je málo (30 aut × 56 vah ≈ 20 kB na generaci).
- **Trať jako jeden řetězec** – 16 000 znaků se vejde do jednoho sloupce i do jednoho POSTu, `TrackGrid` z indexu `y·width + x` udělá políčko.
- **Jedna DB transakce na požadavek** – když něco spadne, neuloží se půlka generací.

## 7. Pravděpodobné otázky

**1. Proč se síť neučí backpropagací?**
Nemáme správné řízení, ke kterému bychom výstup porovnali. Jediná zpětná vazba je skóre celé jízdy, a to evoluce umí použít přímo.

**2. Jak poznáte, že se to opravdu učí?**
V testu na okružní trati dojelo v 1. generaci 1 auto a do 10. generace jich bylo 13. V delším pokusu (semínka 1–16, 360 generací) našel každý běh na každé tehdejší předpřipravené trati aspoň jedno auto v cíli.

**3. Co je fitness a proč zrovna takhle?**
`vzdalenostStartu − nejlepsiDosazenaVzdalenost` z BFS plus bonus `1000 + (1500 − kroky)` za cíl. Průběžná vzdálenost dává signál i autům, která nedojedou, a bonus nutí síť dojet rychle.

**4. Proč pět paprsků a ne víc?**
Pět pokryje −60° až +60°, což stačí na zatáčení, a drží vstup sítě na 6 číslech. Každý paprsek navíc prodlouží genom o H vah.

**5. Jak funguje mutace?**
Každá váha se s pravděpodobností `mutation_rate` posune o náhodné číslo z normálního rozdělení krát `mutation_strength`. Malá změna většiny vah nechá auto dojet, velká udělá skok.

**6. Proč elitismus?**
Dvě nejlepší auta přejdou beze změny. Bez toho by mohla mutace zahodit to, co už fungovalo, a skóre by skákalo nahoru dolů.

**7. Kolik čísel má genom?**
`9·H + 2`. Pro 6 skrytých neuronů 56, pro 10 neuronů 92.

**8. Proč se jízdy neukládají?**
Simulace je deterministická – stejné váhy na stejné trati dají vždy stejnou jízdu. Ukládá se jen genom a skóre, přehrávka se dopočítá.

**9. Co když dva lidé zmáčknou „Trénuj“ současně?**
Transakce zamkne řádek tréninku přes `lockForUpdate()`, takže druhý požadavek naváže na novou poslední generaci. Unikátní index `(training_run_id, number)` navíc odmítne duplicitní číslo generace.

**10. Jak se dá podvádět s časem v žebříčku?**
Nedá. Čas do žebříčku jde jen z `generations.best_time`, což je počet kroků, který spočítal server. Čas z klávesnicového závodu zůstává v prohlížeči a nikam se neposílá.

**11. Proč BFS a ne A*?**
Nepotřebujeme cestu, ale vzdálenost do cíle pro každé políčko. BFS z cílových políček dá celé pole vzdáleností jedním průchodem a používá se i pro fitness.

**12. Proč přenos z lehké tratě na těžkou nepomůže?**
V pokusu se semínky 1–12 a rozpočtem 80 generací dojelo na těžké trati 8 z 12 přenosů proti 12 z 12 u náhodného startu. Pravděpodobné vysvětlení: mutace naučeného auta zůstávají blízko jeho staré strategie, takže hledání začíná ve špatném místě; náhodná populace je rozmanitější.

**13. Jak je to rychlé?**
Na notebooku, na kterém aplikaci předvádím (Intel Core Ultra 9 285H, PHP 8.5), trvá nejhorší případ 45 000 kroků (30 aut × 1500 kroků) 0,45 s bez zápisu do databáze; běžná generace i s uložením je 20–53 ms, protože auta brzy havarují. Limit N6 je 2 s. Změří to `php tools/benchmark-training.php`.

**13a. Proč v nastavení není Adam nebo SGD?**
Adam a SGD posouvají váhy proti gradientu chyby. Tady žádný gradient není: nevíme, jaké zatočení bylo v daném okamžiku správné, známe jen skóre celé jízdy. Obdoby ale existují a aplikace je tak pojmenovává: síla mutace je obdoba learning rate, útlum mutace obdoba learning-rate schedule, skórovací funkce je loss funkce obráceně (loss se snižuje, skóre se zvyšuje).

**13b. Co je přeučení a jak ho aplikace ukazuje?**
Auta trénovaná na jedné trati se naučí její zatáčky, ne řídit. Proto se po každé generaci nejlepší auto projede i po tratích, kde netrénovalo, a celkové skóre je průměr přes všechny čtyři předpřipravené tratě. V mém pokusu měl trénink po 26 generacích jen na Lehké celkové skóre 27,6; po dalších 10 generacích na Kaňonu 67,6, a Monzu, kterou nikdy neviděl, projel za 87,8 bodu.

**13c. Proč je aktivace jen na skryté vrstvě?**
Výstupy jsou zatáčení a plyn v rozsahu −1 až 1, a ten dává `tanh`. ReLU na výstupu by neuměla zatočit doleva ani brzdit, protože záporná čísla zahodí.

**14. Proč SQLite a ne MySQL?**
Dat je málo a škola nemusí nic instalovat. SQLite je soubor v `database/`, migrace i transakce fungují stejně jako v MySQL.

**15. Co byste udělal dál?**
Známe dvě omezení: auto může proklouznout rohem mezi dvěma trávami, protože se kontroluje jen políčko na konci kroku, a trénink běží v jednom queue workeru, takže tréninky více uživatelů se počítají jeden po druhém. Dál by šla 3D přehrávka, která je v plánu jako volitelná.

## 8. Demo scénář

Cíl: za 8–10 minut ukázat, že se auto učí, že to počítá server a že přenos mezi tratěmi má hranice.

1. **Úvod (1 min).** Úvodní stránka: živá ukázka na lehké trati – 11 náhodných aut z 1. generace havaruje, předtrénované auto dojede do cíle (`DemoService`, F17). Říct, že tohle celé spočítal server.
2. **Trať a editor (1 min).** Otevřít `/tracks`. Ukázat mřížku 160 × 100 a typy povrchů. V editoru nakreslit kus trati a zkusit uložit bez cíle – přijde „Na trati chybí cíl.“ To je validace na serveru, ne v prohlížeči.
3. **Nový trénink (1 min).** `/runs/create`, ukázat rozsahy F12 (populace, skrytá vrstva, mutace, semínko). Zvolit náhodné váhy.
4. **Trénink (2 min).** Do pole nastavit 5 generací a zmáčknout „Trénuj“. Na obrazovce přibudou generace, v grafu roste skóre, v přehrávce je víc aut v cíli. Ukázat odpověď `POST /runs/{id}/train` v Network panelu: jedno JSON, žádný požadavek na krok.
5. **Předtrénovaný start (1 min).** Založit druhý trénink na stejné trati s „Začít z: předtrénovaný model“. První generace má auta v cíli hned, u náhodného startu ne.
6. **Monza a závod (2 min).** Otevřít Monza trénink, přehrát nejlepší generaci, pak „Závod proti AI“ a projet pár zatáček klávesnicí. Říct, že soupeř je přehrávka spočítaná serverem. Po dojetí prohlížeč pošle jen klávesy, server jízdu zopakuje v PHP a teprve pak čas zapíše do tabulky „Řidiči“ (F23). Podvržený čas tak nejde poslat: server ho nikdy nepřebírá, vždy si ho spočítá sám. Hranice: ověření dokazuje, že kolo jde touto fyzikou odjet, ne že ho řídil člověk. Skript, který klávesy spočítá předem, by prošel. Po úpravě trati server všechna uložená kola zopakuje znovu a ta, která už nedojedou, smaže.
7. **Přenos a jeho hranice (1 min).** Ukázat tabulku startérů: model z těžké trati dojede lehkou (174 kroků) i Monzu (362), model z lehké trati na těžké neuspěje. To je negativní přenos z `progress.md`.
8. **Kód (1 min).** Otevřít `app/Neuro/NeuralNetwork.php` a `Evolution.php` – pár desítek řádků, žádná knihovna. Zmínit, že `app/Neuro` nezná Laravel a má vlastní unit testy.
9. **Čísla a testy (30 s).** `composer test` a `php tools/benchmark-training.php`: nejhorší generace 0,45 s z limitu 2 s (N6).
