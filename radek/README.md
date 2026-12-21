# Neuroauta

Školní projekt do WP_3D. Webová aplikace v Laravelu, kde se autíčka s malou neuronovou sítí učí jezdit po nakreslené trati.

- [Požadavky](docs/pozadavky.md)
- [Plán a harmonogram](docs/plan.md)
- [Architektura](docs/architektura.md)
- [Podklady k obhajobě](docs/obhajoba.md)

## Co je potřeba

- PHP 8.3 nebo novější s rozšířeními `pdo_sqlite`, `mbstring`, `openssl`
- Composer 2

Node ani npm potřeba nejsou, JavaScript a CSS jsou obyčejné soubory v `public/`.

## Spuštění

Ve složce `radek/`:

```bash
composer setup
php artisan db:seed
composer dev
```

`composer setup` nainstaluje balíčky, vytvoří `.env`, vygeneruje klíč, založí `database/database.sqlite` a spustí migrace. `php artisan db:seed` přidá čtyři základní tratě se startovními modely a šest skutečných okruhů bez rekordů. Nordschleife slouží jen k testování. `composer dev` spustí server na http://localhost:8000.

## Závod a správa

Po natrénování aspoň jedné generace otevři z tréninku „Závod proti AI“. Na počítači řídíš šipkami proti přehrávce nejlepšího uloženého auta a Escape závod pozastaví. Čas hráče zůstává v prohlížeči.

Pro správu založ účet a v terminálu spusť `php artisan make:admin <e-mail>`. Potom v aplikaci otevři „Správa“ pro účty, tratě a tréninky.

## Testy

```bash
composer test
```

Volitelná kontrola fyziky klávesnicového závodu (Node.js 22+):

```bash
node --test tests/Browser/race-physics.test.mjs
```
