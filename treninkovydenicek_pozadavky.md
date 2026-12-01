# Specifikace požadavků – Tréninkový deníček (Laravel)

Cílem aplikace je jednoduchá evidence tréninkových plánů a odtrénovaných sérií ve webovém rozhraní postaveném na frameworku Laravel.

## 1. Funkční požadavky

### Správa uživatelů
* **Registrace, přihlášení a odhlášení:** Uživatel si může vytvořit účet (jméno, e-mail, heslo), přihlásit se a odhlásit pomocí připraveného řešení (např. Laravel Breeze).
* **Samostatná data uživatele:** Každý přihlášený uživatel pracuje pouze se svými tréninkovými plány a záznamy. Nepřihlášený uživatel nemá přístup ke správě dat.

### Tréninkové plány (`WorkoutPlan`)
* **Vytvoření a seznam plánů:** Uživatel může založit nový tréninkový plán (např. *„Den nohou“* nebo *„Horní část těla“*) a zobrazit přehled svých plánů.
* **Správa a smazání plánu:** Uživatel může upravit název plánu nebo plán smazat (včetně souvisejících záznamů podle nastavení vazby v databázi).

### Záznamy tréninků a historie (`WorkoutLog`)
* **Zápis odtrénovaného cviku:** Uživatel může ke zvolenému plánu zapsat záznam tréninku obsahující název cviku (textově), počet sérií, počet opakování, váhu v kg a datum.
* **Historie a mazání záznamů:** Uživatel může prohlížet své zapsané záznamy v přehledné historii a nepotřebné či chybně zadané záznamy smazat.

## 2. Nefunkční požadavky

### Architektura a data
* **Struktura aplikace:** Dodržení základního rozdělení MVC v Laravelu (modely `User`, `WorkoutPlan`, `WorkoutLog`, příslušné kontrolery, routy a Blade šablony).
* **Databáze a migrace:** Tabulky a jejich vztahy jsou definovány v migracích a obsluhovány přes Eloquent ORM.

### Bezpečnost
* **Ochrana účtu a formulářů:** Hesla se ukládají zahashovaná, formuláře jsou chráněny proti CSRF útokům a Blade šablony bezpečně escapují výstup.
* **Omezení přístupu k záznamům:** Dotazy a akce v kontrolerech jsou vázány na přihlášeného uživatele, aby nemohl číst ani mazat cizí data.

### Použitelnost, výkon a údržba
* **Ovládání a validace:** Formuláře mají základní validaci (vyplnění povinných polí, platné datum, číselné hodnoty u sérií, opakování a váhy) a zobrazují srozumitelné hlášky.
* **Responzivita a výkon:** Rozhraní je použitelné na počítači i mobilu a stránky se načítají bez zbytečného zdržení.
* **Verzování a dokumentace:** Projekt je uložen v Gitu s přehlednými commity a obsahuje `README.md` se základním návodem na instalaci a spuštění.