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

Jediné místo, kde se fyzika opakuje, je auto hráče v závodě (F21). Je to asi 40 řádků JS a do žebříčku se nepočítá (F23), takže nevadí, když se o kousek liší.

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

Pokračování (F15) = vezmu genomy poslední generace a jedu dál. Přenos (F16) = nová populace jsou zmutované kopie nejlepšího genomu jiného tréninku (musí mít stejné H). Předtrénovaný model (F17) = trénink na lehké trati, který přidá seeder.

## Třídy v `app/Neuro`

| Třída | Co dělá |
|-------|---------|
| `TrackGrid` | Načte řetězec tratě, řekne typ políčka, spočítá BFS vzdálenosti, ověří trať. |
| `NeuralNetwork` | Z genomu a velikosti H udělá síť, `forward(array $inputs): array`. |
| `Car` | Stav auta a jeden krok fyziky. |
| `Simulation` | Pustí celou generaci na trati, vrátí skóre a (když je potřeba) trasy pro přehrání. |
| `Evolution` | Výběr, křížení, mutace, náhodné genomy. |

Controller volá jen `Simulation` a `Evolution`, nic nepočítá sám.

## Databáze

```
users
  id, name, email, password, is_admin, timestamps

tracks
  id, user_id (null u předpřipravených), name,
  difficulty (easy/medium/hard, null u uživatelských),
  is_public, cells (text 16 000 znaků), start_x, start_y, start_angle,
  timestamps

training_runs
  id, user_id, track_id, parent_run_id (null, odkud se přenášelo),
  population_size, hidden_size, mutation_rate, mutation_strength, seed,
  timestamps

generations
  id, training_run_id, number,
  genomes (JSON, váhy všech aut),
  best_fitness, avg_fitness, finished_count, best_time (počet kroků, null),
  timestamps
```

Vztahy: `User hasMany Track, TrainingRun`. `Track hasMany TrainingRun`. `TrainingRun hasMany Generation`, `belongsTo parent TrainingRun`.

Žebříček (F22) nemá vlastní tabulku. Je to dotaz: pro předpřipravenou trať nejmenší `best_time` z generací, seskupené podle uživatele.

Velikost: 30 aut × 56 vah ≈ 1700 čísel na generaci, asi 20 kB JSON. 100 generací je 2 MB, to SQLite zvládne.

## Obrazovky

| URL | Co tam je |
|-----|-----------|
| `/` | Úvod, odkazy na 3 předpřipravené tratě a žebříčky |
| `/register`, `/login` | Formuláře |
| `/tracks` | Moje tratě a veřejné tratě |
| `/tracks/create`, `/tracks/{id}/edit` | Editor |
| `/tracks/{id}` | Detail tratě, tréninky na ní, žebříček |
| `/runs/create?track={id}` | Parametry nového tréninku |
| `/runs/{id}` | Přehrávání, posuvník generací, graf, tlačítko „Trénuj N“ |
| `/runs/{id}/race` | Závod proti nejlepšímu autu |
| `/admin/users` | Správa uživatelů |

JSON pro JS: `POST /runs/{id}/train`, `GET /runs/{id}/generations/{n}/replay`.

## Větve a Pull Requesty

Projekt je ve složce `radek/`. Každý PR má vlastní větev `radek-<co>` z aktuálního `main`. Když ještě není předchozí PR mergnutý, nová větev vychází z té předchozí. Commity jsou malé, každý dělá jednu věc a projde testy.

| # | Větev | Obsah | Požadavky | Hotovo do |
|---|-------|-------|-----------|-----------|
| 0 | `radek` | Tento plán a požadavky | – | 1. 12. |
| 1 | `radek-setup` | Čistý Laravel v `radek/`, SQLite, layout, README | N16 | 5. 12. |
| 2 | `radek-auth` | Registrace, přihlášení, role admin, testy | F1–F5, N8 | 8. 12. |
| 3 | `radek-tracks` | Tabulka tratí, editor se štětcem, `TrackGrid` + BFS, práva | F6–F10, N9, N10 | 13. 12. |
| 4 | `radek-neuro` | `NeuralNetwork`, `Car`, `Simulation`, `Evolution` + unit testy, bez UI | N1–N3, N6 | 17. 12. |
| 5 | `radek-training` | Tréninky, generace, tlačítko trénuj, přehrávání, posuvník, graf | F12–F15, F18–F20 | 21. 12. |
| 6 | `radek-presets` | 3 tratě, předtrénovaný model, přenos, žebříček | F11, F16, F17, F22 | 23. 12. |
| 7 | `radek-race-admin` | Závod proti AI, administrace | F21, F23–F25 | 30. 12. |
| 8 | `radek-final` | Opravy, úklid, poznámky k obhajobě | – | 3. 1. |

Co je nutné a co jde vynechat, když nebude čas: PR 1–6 jsou jádro. PR 7 je navíc, závod jde zkrátit nebo vypustit.

Kontrola před každým PR: diff mění jen `radek/`, testy projdou, `.env` a `vendor/` nejsou v gitu.

## Rizika

- PHP je na simulaci pomalé. Když jedna generace potrvá přes 2 s, zmenším mřížku senzorů (krok 2 políčka) nebo počet kroků.
- Auta se nenaučí těžkou trať. Proto je přenos z lehčí trati a předtrénovaný model.
- Vánoce. Mezi 24. a 26. 12. nepočítám s prací, rezerva je PR 8.
