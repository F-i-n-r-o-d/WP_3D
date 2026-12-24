# Přijdu! – fáze 1 (základ)

Webová aplikace pro plánování akcí, ve které dané slovo něco stojí. Požadavky jsou v [`../pozadavky.md`](../pozadavky.md).

**Autor:** Jiří Licek · **Předmět:** Webové projekty · **Technologie:** Laravel 13, PHP 8.4, Blade, Tailwind CSS, Alpine.js, SQLite

## Co fáze 1 umí

| Požadavek | Stav |
|---|---|
| FR-01 Registrace, přihlášení, odhlášení, obnova hesla, profil | hotovo |
| FR-02 Seznam nadcházejících akcí (stránkování, hledání, filtry, pás 7 dní, stav akce) | hotovo |
| FR-03 Detail akce (obsazenost, minimum, „chybí ještě X“, odpočet do uzávěrky, mapa) | hotovo |
| FR-04 Vytvoření, úprava a smazání vlastní akce s validací | hotovo |
| FR-05 Přihlášení na akci a odhlášení (kapacita v transakci se zámkem, ne vlastní/plná/proběhlá akce, odhlášení do uzávěrky, kauce se strhává a vrací) | hotovo |
| FR-09 Peněženka: 100 SLV po registraci, zůstatek, adresa, historie pohybů | hotovo (fáze 2) |
| FR-11 Moje akce, Moje přihlášky | hotovo |
| FR-12 Admin: role a blokace uživatelů, úprava a mazání libovolné akce | hotovo |
| FR-10 Řetězec bloků: bloky s SHA-256, stránka Průzkumník řetězce a ověření neporušenosti | hotovo (fáze 2) |
| FR-07 Check-in kódem od organizátora | hotovo (fáze 2) |
| FR-06 Po uzávěrce se akce sama potvrdí, nebo zruší a vrátí kauce | hotovo (fáze 2) |
| FR-08 Po skončení se kauce vrátí přítomným a kauce nepřítomných se mezi ně rozdělí | hotovo (fáze 2) |

Databáze už obsahuje všechny sloupce potřebné pro fázi 2 (minimum, uzávěrka, kauce, stav, check-in kód).

## Spuštění

Potřeba: PHP 8.3+, Composer, Node.js.

```bash
composer install
npm install
npm run build
cp .env.example .env        # ve Windows: copy .env.example .env
php artisan key:generate
php artisan migrate --seed  # vytvoří SQLite databázi a ukázková data
php artisan serve
```

Aplikace poběží na http://127.0.0.1:8000.

## Testy

```bash
php artisan test
```

`tests/Feature/EventResolverTest.php` ověřuje zrušení akce bez minima, vyúčtování kaucí a neporušenost řetězce.

## Testovací účty

Všechny mají heslo `heslo123` (jen pro lokální vývoj).

| E-mail | Role |
|---|---|
| admin@prijdu.test | admin |
| jirka@prijdu.test | uživatel |
| petra@prijdu.test | uživatel |
| tomas@prijdu.test | uživatel |

## Struktura (to podstatné)

- `app/Models/Event.php` – akce, stavy, výpočet volných míst a chybějících lidí
- `app/Http/Controllers/EventController.php` – seznam, detail, CRUD, Moje akce
- `app/Http/Controllers/RegistrationController.php` – přihlášky s kontrolou kapacity v transakci
- `app/Services/TokenService.php` – jediné místo, kde vznikají bloky a mění se zůstatky SLV
- `app/Services/EventResolver.php` – vyhodnocení akcí po uzávěrce a po skončení (`php artisan events:resolve`, jinak se spouští samo při načtení stránky)
- `app/Services/ChainVerifier.php` – ověření řetězce, vrátí první porušený blok
- `app/Models/Block.php` – blok řetězce a výpočet hashe
- `app/Http/Controllers/CheckinController.php` – potvrzení účasti kódem
- `app/Http/Controllers/WalletController.php` – peněženka
- `app/Http/Controllers/Admin/UserController.php` – správa uživatelů
- `app/Policies/EventPolicy.php` – kdo smí akci upravit (autor nebo admin)
- `app/Http/Requests/EventRequest.php` – validace formuláře akce s českými hláškami
- `database/migrations/` – tabulky `users` (+ role), `events`, `event_user`
- `database/seeders/DatabaseSeeder.php` – ukázková data
- `resources/views/` – Blade šablony, vlastní retro vzhled (barvy v `resources/css/app.css`, den a noc)
- `lang/cs*` – české překlady
