# Evidence docházky

Školní projekt (WP_3D) – jednoduchá evidence docházky zaměstnanců v Laravelu (MVC).

- Přihlášený administrátor spravuje zaměstnance a vidí jejich docházku.
- Na stránce terminálu zaměstnanec zadá svůj PIN a klikne na **Příchod** nebo **Odchod**.

## Technologie

- PHP 8.2+, Laravel 12
- Laravel Breeze (Blade) – registrace a přihlášení
- SQLite databáze
- Tailwind CSS (sestavení přes Vite, potřeba Node.js)

## Instalace

```bash
# 1. PHP závislosti
composer install

# 2. Konfigurace
cp .env.example .env
php artisan key:generate

# 3. Databáze (SQLite soubor + tabulky + testovací data)
touch database/database.sqlite
php artisan migrate --seed

# 4. CSS a JS
npm install
npm run build

# 5. Spuštění
php artisan serve
```

Aplikace pak běží na <http://127.0.0.1:8000>.

Na Windows místo `cp` použijte `copy .env.example .env` a místo `touch` vytvořte prázdný soubor `database/database.sqlite`.

## Testy

```bash
php artisan test
```

## Struktura (fáze 1)

| Soubor / složka | Co dělá |
|---|---|
| `routes/web.php` | Úvodní stránka, dashboard a profil |
| `routes/auth.php` | Routy pro přihlášení, registraci a obnovu hesla (Breeze) |
| `app/Http/Controllers/Auth/` | Kontrolery přihlášení a registrace (Breeze) |
| `resources/views/` | Blade šablony (`auth/`, `layouts/`, `welcome.blade.php`) |
| `lang/cs.json`, `lang/cs/` | České texty a chybové hlášky |
