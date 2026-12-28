# Evidence docházky

Školní projekt (WP_3D) – jednoduchá evidence docházky zaměstnanců v Laravelu (MVC).

## Co aplikace umí

- **Registrace a přihlášení** administrátora.
- **Zaměstnanci** – seznam, přidání, úprava a smazání. Každý zaměstnanec má jedinečný čtyřmístný PIN. Administrátor vidí jen svoje zaměstnance.
- **Terminál** (`/terminal`) – veřejná stránka, kde zaměstnanec zadá PIN a klikne na **Příchod** nebo **Odchod**. Nejde zapsat dva příchody za sebou ani odchod bez příchodu.
- **Docházka** – výpis záznamů s filtrem podle zaměstnance a data, stránkování, oprava a smazání záznamu.
- **Měsíční přehled** – odpracovaný čas každého zaměstnance za zvolený měsíc.
- **Přehled** – kdo je právě v práci.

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

## Testovací data

| Co | Údaje |
|---|---|
| Administrátor | `test@example.com`, heslo `password` |
| Aktivní zaměstnanci (PIN) | Jan Novák `1234`, Eva Svobodová `2345`, Petr Dvořák `3456` |
| Neaktivní zaměstnanec (PIN) | Lucie Černá `4567` – terminál ji odmítne |

## Testy

```bash
php artisan test
```

## Struktura

| Soubor / složka | Co dělá |
|---|---|
| `routes/web.php` | Adresy stránek |
| `app/Models/` | `User` (administrátor), `Employee` (zaměstnanec), `Attendance` (záznam docházky) |
| `app/Http/Controllers/EmployeeController.php` | Správa zaměstnanců |
| `app/Http/Controllers/TerminalController.php` | Zápis příchodu a odchodu |
| `app/Http/Controllers/AttendanceController.php` | Výpis, oprava a mazání docházky |
| `app/Http/Controllers/ReportController.php` | Měsíční přehled |
| `app/Http/Controllers/DashboardController.php` | Kdo je právě v práci |
| `app/Http/Controllers/Auth/` | Přihlášení a registrace (Breeze) |
| `resources/views/` | Blade šablony |
| `database/migrations/` | Struktura databáze |
| `database/seeders/` | Testovací data |
| `lang/cs.json`, `lang/cs/` | České texty a chybové hlášky |
| `tests/` | Automatické testy |

## Databáze

- **users** 1 : N **employees** – administrátor má víc zaměstnanců
- **employees** 1 : N **attendances** – zaměstnanec má víc záznamů docházky; prázdný `check_out` znamená, že je v práci
