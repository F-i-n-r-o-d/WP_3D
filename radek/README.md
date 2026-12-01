# Neuroauta

Školní projekt do WP_3D. Webová aplikace v Laravelu, kde se autíčka s malou neuronovou sítí učí jezdit po nakreslené trati.

- [Požadavky](docs/pozadavky.md)
- [Plán a harmonogram](docs/plan.md)
- [Architektura](docs/architektura.md)

## Co je potřeba

- PHP 8.3 nebo novější s rozšířeními `pdo_sqlite`, `mbstring`, `openssl`
- Composer 2

Node ani npm potřeba nejsou, JavaScript a CSS jsou obyčejné soubory v `public/`.

## Spuštění

Ve složce `radek/`:

```bash
composer setup
composer dev
```

`composer setup` nainstaluje balíčky, vytvoří `.env`, vygeneruje klíč, založí `database/database.sqlite` a spustí migrace. `composer dev` spustí server na http://localhost:8000.

## Testy

```bash
composer test
```
