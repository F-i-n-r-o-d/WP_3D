# Evidence výdajů

Webová aplikace v Laravelu na evidenci výdajů. Požadavky jsou v souboru [pozadavky.md](pozadavky.md).

## Spuštění

```
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Pak otevřít http://localhost:8000

Testovací účet: `test@example.com` / `password`

## Databáze

- `categories` - kategorie a podkategorie (podkategorie má vyplněné `parent_id`)
- `expenses` - výdaje (částka, datum, poznámka, kategorie a podkategorie)
