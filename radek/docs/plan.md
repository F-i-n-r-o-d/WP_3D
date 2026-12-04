# Neuroauta – plán

Jak to postavit a v jakém pořadí. Požadavky (F1–F25, N1–N16) jsou v [pozadavky.md](pozadavky.md).

## Rozdělení PHP a JS

| PHP (server) | JS (prohlížeč) |
|--------------|----------------|
| Přihlášení, práva, ukládání do DB | Kreslení tratě štětcem, přichycení k mřížce |
| Kontrola tratě (dá se dojet do cíle?) | Přehrávání jízd, které spočítal server |
| Fyzika auta, senzory, neuronová síť | Posuvník generací, graf |
| Genetický algoritmus | Auto hráče v závodě proti AI |

Proč takhle: kdyby fyzika běžela v JS a PHP jen ukládalo, Laravel by byl jen úložiště. Kdyby JS posílal serveru každý krok, bylo by to 60 požadavků za sekundu. Takhle je jeden požadavek na N generací.

Jediné místo, kde se fyzika opakuje, je auto hráče v závodě (F21). Hráč se řídí klávesnicí, soupeř je přehrávka spočítaná serverem. Výsledek závodu se zobrazí jen hráči a nezapisuje se do žebříčku (F23).

## Jak se auto učí

### Trať jako mřížka

Trať je mřížka 160 × 100 políček, uložená jako jeden řetězec, kde každý znak je typ políčka:

```
.  tráva    #  silnice   m  bláto   i  led
w  voda     b  most      F  cíl
```

Start se ukládá zvlášť (x, y, úhel).

Když se trať ukládá, server pustí BFS (prohledávání do šířky) od cílových políček po sjízdných políčkách. Každé políčko dostane číslo: kolik kroků je od cíle. Když start číslo nedostane, trať se neuloží (F9). Stejná čísla se pak používají ke skóre.

### Auto a senzory

Auto má polohu `x, y`, úhel a rychlost. Jeden krok simulace:

1. Pět paprsků pod úhly -60°, -30°, 0°, 30°, 60°. Každý jde po 1 políčku, max. 20 políček, dokud nenarazí na trávu nebo vodu. Vstup sítě = vzdálenost / 20, tedy 0 až 1.
2. Šestý vstup je rychlost / max. rychlost.
3. Síť vrátí dvě čísla od -1 do 1: zatáčení a plyn.
4. `uhel += zataceni * maxZataceni`, `rychlost += plyn * zrychleni`, rychlost se omezí podle povrchu (bláto polovina, na ledu se zatáčí jen z 40 %).
5. Posun o rychlost ve směru úhlu. Když je auto na trávě nebo ve vodě, končí.

Auto končí taky po 1500 krocích, v cíli, nebo když se 150 kroků nepřiblížilo k cíli (aby se netočilo v kruhu).

### Neuronová síť

6 vstupů → skrytá vrstva (H neuronů, tanh) → 2 výstupy (tanh).

Počet vah pro H = 6: `6·6 + 6` (vstup → skrytá vrstva, s biasy) `+ 6·2 + 2` (skrytá → výstup) `= 56`. Všechny váhy auta jsou jedno pole čísel, „genom“.

Výpočet jednoho neuronu: `tanh(w1·x1 + w2·x2 + ... + b)`. Příklad: vstupy `[0.5, 1.0]`, váhy `[0.4, -0.2]`, bias `0.1` → `0.2 - 0.2 + 0.1 = 0.1` → `tanh(0.1) ≈ 0.0997`.

### Skóre (fitness)

`skore = vzdalenostStartu - nejmensiDosazenaVzdalenost` (z BFS čísel). Když auto dojede do cíle, dostane bonus `1000 + (1500 - pocetKroku)`, takže rychlejší auto v cíli má víc.

### Evoluce

Z jedné generace do další:

1. Seřadit auta podle skóre.
2. 2 nejlepší auta přejdou beze změny (elitismus).
3. Zbytek: dvakrát turnajový výběr (vyberu 3 náhodná auta, vezmu nejlepší), z dvou rodičů křížení (každá váha náhodně od jednoho z nich).
4. Mutace: každá váha se s pravděpodobností `p` posune o náhodné číslo z normálního rozdělení krát síla mutace.

Náhodná čísla jdou přes seed uložený u tréninku, aby šel výsledek zopakovat (N3).

Pokračování (F15) navazuje na genomy poslední generace. Při přenosu (F16) se velikost skryté vrstvy převezme ze zdrojového tréninku. První auto použije nejlepší genom z jeho poslední generace beze změny, ostatní jeho mutace. Předtrénovaný model (F17) funguje stejně. Seeder ho uloží jako trénink bez uživatele s jediným genomem z lehké trati.

## Třídy v `app/Neuro`

| Třída | Co dělá |
|-------|---------|
| `TrackGrid` | Načte řetězec tratě, řekne typ políčka, spočítá BFS vzdálenosti, ověří trať. |
| `NeuralNetwork` | Z genomu a velikosti H udělá síť, `forward(array $inputs): array`. |
| `Car` | Stav auta a jeden krok fyziky. |
| `Simulation` | Pustí celou generaci na trati, vrátí skóre a (když je potřeba) trasy pro přehrání. |
| `Evolution` | Výběr, křížení, mutace, náhodné genomy. |

Controller deleguje trénink a přehrávku na `TrainingService`. Služba volá `Simulation` a `Evolution` a ukládá generace.

## Databáze

```
users
  id, name, email, password, is_admin, timestamps

tracks
  id, user_id (null u předpřipravených), name,
  difficulty (easy/medium/hard, null u uživatelských),
  is_public, width, height, cells (text 16 000 znaků při 160 × 100), start_x, start_y, start_angle,
  timestamps

training_runs
  id, user_id (null u předtrénovaného modelu), track_id,
  parent_run_id (zdroj přenosu, jinak null),
  population_size, hidden_size, mutation_rate, mutation_strength, seed,
  timestamps

generations
  id, training_run_id, number,
  genomes (JSON, váhy všech aut), fitness (JSON, skóre po autech),
  best_fitness, avg_fitness, finished_count, best_time (počet kroků, null),
  timestamps
```

Vztahy: `User hasMany Track, TrainingRun`. `Track hasMany TrainingRun`. `TrainingRun hasMany Generation`, `belongsTo parent TrainingRun`.

Žebříček (F22) nemá vlastní tabulku. Je to dotaz: pro předpřipravenou trať nejmenší `best_time` z generací, seskupené podle uživatele.

Velikost: 30 aut × 56 vah ≈ 1700 čísel na generaci, asi 20 kB JSON. 100 generací je 2 MB, to SQLite zvládne.

## Obrazovky

| URL | Co tam je |
|-----|-----------|
| `/` | Úvod s ukázkovou jízdou |
| `/register`, `/login` | Formuláře |
| `/tracks` | Předpřipravené, vlastní a veřejné tratě |
| `/tracks/create`, `/tracks/{id}/edit` | Editor |
| `/tracks/{id}` | Detail tratě, tréninky na ní, žebříček |
| `/runs/create?track={id}` | Parametry nového tréninku |
| `/runs/{id}` | Přehrávání, posuvník generací, graf, tlačítko „Trénuj N“ |
| `/runs/{id}/race` | Plánovaný závod proti nejlepšímu autu |
| `/admin/users` | Plánovaná správa uživatelů |

JSON pro JS: `POST /runs/{id}/train`, `GET /runs/{id}/generations/{n}/replay`.

## Stav k 4. 12. 2026

- Soukromé `main` má přihlášení, editor, tři tratě, trénink s přehrávkou a přenos z vlastního nebo předtrénovaného modelu. Graf na stránce tréninku zatím zobrazuje jeden trénink.
- Žebříček předpřipravených tratí (F22) je v soukromé větvi `tomas/leaderboard`. Řadí podle nejrychlejšího dokončení na dané trati a zobrazuje jeden výsledek na uživatele.
- Ve školním repozitáři jsou otevřené navazující PR [#31](https://github.com/F-i-n-r-o-d/WP_3D/pull/31), [#32](https://github.com/F-i-n-r-o-d/WP_3D/pull/32) a [#33](https://github.com/F-i-n-r-o-d/WP_3D/pull/33). #33 obsahuje změny do editoru a přenosu včetně.
- Modely aut a okolí jsou připravené. Prohlížeč zatím používá 2D canvas. Modely ani souřadnice Monzy samy o sobě netvoří hratelnou trať.

## Zbývající práce

| Pořadí | Co dokončit | Jak poznáme, že to funguje |
|--------|-------------|-----------------------------|
| 1 | Porovnání tréninků (F20) | V jednom grafu jsou nejlepší i průměrná skóre po generacích. Lze přidat vlastní tréninky stejné tratě. Server odmítne cizí trénink i trénink z jiné tratě. |
| 2 | Veřejné tratě a žebříčky | Host vidí veřejné a předpřipravené tratě a jejich dostupné žebříčky. Soukromá trať a cizí trénink zůstanou nepřístupné. Editor a trénování vyžadují přihlášení. |
| 3 | Závod a administrace (F21, F23–F25) | Na počítači jde závodit proti přehrávce. Čas hráče se do žebříčku neukládá. Správu účtů a moderaci tratí a tréninků kontroluje server. |
| 4 | Odevzdání a obhajoba (N6, N12–N16) | Čistý checkout jde spustit podle README. Projdou testy, ověření v Chrome a Firefoxu, mobilní přehrávka a měření na školním PC. Na lehké trati lze předvést rozdíl mezi náhodným a předtrénovaným startem. |

Volitelné po ověření požadavků: 3D přehrávka s kamerou shora a u trati. Načítá se až po otevření 3D pohledu. Vygenerované bariéry a další detaily respektují okraj silnice a nemění kolize. První verze použije jen modely, které se do prostoru tratě vejdou. Přehled modelů a velikostí je v [racing-assets.md](racing-assets.md).

## Školní PR a termín

Soukromá větev slouží k vývoji a ověření. Do školního repozitáře se přenášejí hotové commity do `radek/`. Pokud předchozí PR stále čeká, další větev na něj navazuje. Před otevřením zkontrolujeme diff proti základní větvi PR, slučitelnost s aktuálním školním `main` a testy ve školním checkoutu. `.env` a `vendor/` do gitu nepatří.

Finální PR musí být hotový před první hodinou po vánočních prázdninách. Na kontrolu a opravy je vyhrazený čas po dokončení funkcí. Pokud se práce protáhne, odloží se volitelná 3D přehrávka a Monza. Rozsah dohodnutých požadavků se řeší zvlášť.

## Rizika

- N6 zatím potřebuje měření na školním PC. Pokud simulace překročí 2 s na generaci pro 30 aut, nejdřív změříme, kde tráví čas. Změny fyziky nebo senzorů mohou změnit výsledky a platnost předtrénovaného modelu.
- Dosažitelný cíl podle BFS nezaručuje, že se auto naučí projet složitou trať. Pro obhajobu použijeme ověřený trénink na lehké trati.
- Školní PR čekají na review. Před finálním odevzdáním je potřeba ověřit, že na sebe navazují a žádný neblokuje poslední změny.
