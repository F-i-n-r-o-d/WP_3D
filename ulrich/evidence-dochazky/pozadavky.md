# Evidence docházky – požadavky projektu

**Autor:** Matěj Ulrich
**Předmět:** WP_3D
**Technologie:** Laravel (MVC), PHP, MySQL

## 1. Popis projektu

Webová aplikace pro evidenci docházky zaměstnanců v menší firmě. Zaměstnanec si v aplikaci zaznamená příchod a odchod z práce, případně začátek a konec pauzy, a vidí přehled svých odpracovaných hodin. Vedoucí (administrátor) vidí docházku všech zaměstnanců, může ji opravovat a schvalovat nepřítomnosti (dovolená, nemoc).

Cílem je nahradit papírovou nebo Excelovou docházku jednoduchým systémem, který spočítá odpracované hodiny automaticky.

## 2. Uživatelské role

| Role | Popis |
|------|-------|
| **Nepřihlášený uživatel** | Vidí jen přihlašovací a registrační stránku. |
| **Zaměstnanec** | Zapisuje svou docházku, vidí své záznamy a statistiky, žádá o nepřítomnost. |
| **Administrátor (vedoucí)** | Spravuje zaměstnance, vidí a opravuje docházku všech, schvaluje nepřítomnosti. |

## 3. Funkční požadavky

### 3.1 Registrace a přihlášení

- **F1** – Uživatel se může zaregistrovat pomocí jména, e-mailu a hesla (heslo se zadává dvakrát pro kontrolu).
- **F2** – Uživatel se může přihlásit e-mailem a heslem a odhlásit se.
- **F3** – Nově registrovaný uživatel má automaticky roli *zaměstnanec*. Roli *administrátor* může přidělit jen jiný administrátor.
- **F4** – Při chybném přihlášení se zobrazí srozumitelná chybová hláška.

### 3.2 Zápis docházky (zaměstnanec)

- **F5** – Na hlavní stránce (dashboard) je tlačítko **Příchod** a **Odchod**. Aplikace uloží aktuální datum a čas.
- **F6** – Zaměstnanec může zaznamenat **začátek a konec pauzy**. Pauza se odečte od odpracované doby.
- **F7** – Aplikace nedovolí nelogické akce (např. dva příchody za sebou bez odchodu, odchod bez příchodu).
- **F8** – Dashboard ukazuje aktuální stav (v práci / na pauze / mimo práci) a dnešní odpracovaný čas.
- **F9** – K záznamu lze připsat krátkou poznámku (např. „práce z domu“, „služební cesta“).

### 3.3 Přehledy (zaměstnanec)

- **F10** – Zaměstnanec vidí seznam svých záznamů docházky s filtrem podle měsíce.
- **F11** – Aplikace automaticky spočítá odpracované hodiny za den a za měsíc.
- **F12** – Zaměstnanec vidí počet hodin přesčasů (nad 8 hodin denně).

### 3.4 Nepřítomnosti

- **F13** – Zaměstnanec může podat žádost o nepřítomnost (dovolená, nemoc, lékař) s datem od–do a důvodem.
- **F14** – Žádost má stav *čeká na schválení*, *schváleno* nebo *zamítnuto*.
- **F15** – Zaměstnanec vidí stav svých žádostí.

### 3.5 Administrace (vedoucí)

- **F16** – Administrátor vidí seznam všech zaměstnanců a kdo je právě v práci.
- **F17** – Administrátor může zobrazit docházku libovolného zaměstnance za zvolený měsíc.
- **F18** – Administrátor může upravit nebo smazat chybný záznam docházky (např. zapomenutý odchod).
- **F19** – Administrátor může schválit nebo zamítnout žádost o nepřítomnost.
- **F20** – Administrátor může zaměstnance deaktivovat (nemůže se pak přihlásit) a změnit mu roli.
- **F21** – Administrátor může exportovat měsíční docházku zaměstnance do CSV.

## 4. Nefunkční požadavky

### 4.1 Technologie a architektura

- **N1** – Aplikace je napsaná ve frameworku **Laravel** a dodržuje architekturu **MVC** (modely, kontrolery, Blade šablony).
- **N2** – Data se ukládají do relační databáze **MySQL**. Struktura databáze se vytváří přes **Laravel migrace**, testovací data přes **seedery**.
- **N3** – Vztahy mezi tabulkami (uživatel → záznamy docházky, uživatel → žádosti) jsou řešené přes Eloquent ORM.

### 4.2 Bezpečnost

- **N4** – Hesla se ukládají zahashovaná (bcrypt přes `Hash` v Laravelu), nikdy v čitelné podobě.
- **N5** – Všechny formuláře jsou chráněné **CSRF tokenem**.
- **N6** – Stránky pro přihlášené uživatele jsou chráněné middlewarem `auth`, administrace vlastním middlewarem pro roli administrátora.
- **N7** – Zaměstnanec nemůže zobrazit ani upravit cizí docházku (ani ručním změněním URL).
- **N8** – Všechny vstupy od uživatele se validují na straně serveru (Laravel validace).

### 4.3 Použitelnost a vzhled

- **N9** – Uživatelské rozhraní je v češtině a je jednoduché – zapsání příchodu/odchodu je na jedno kliknutí.
- **N10** – Aplikace je **responzivní** a dá se pohodlně používat i na mobilu.
- **N11** – Po každé akci (uložení, chyba) se zobrazí krátká zpráva pro uživatele.

### 4.4 Výkon a spolehlivost

- **N12** – Stránky se načtou do 2 sekund při běžném počtu dat (desítky zaměstnanců, tisíce záznamů).
- **N13** – Čas příchodu a odchodu určuje server, ne prohlížeč uživatele, aby nešel podvrhnout.
- **N14** – Aplikace používá časové pásmo `Europe/Prague`.

### 4.5 Vývoj a odevzdání

- **N15** – Projekt je verzovaný v **Gitu** a nahraný na GitHub do složky `ulrich`.
- **N16** – Vývoj probíhá průběžně s pravidelnými commity a pull requesty.
- **N17** – Projekt obsahuje `README.md` s popisem instalace (`composer install`, `.env`, `php artisan migrate --seed`).
- **N18** – Kód je přehledný, s rozumným pojmenováním tříd, metod a proměnných.

## 5. Datový model (návrh)

- **users** – id, jméno, e-mail, heslo, role (zaměstnanec/admin), aktivní, časy vytvoření
- **attendance_records** – id, user_id, typ (příchod, odchod, začátek pauzy, konec pauzy), čas, poznámka
- **absence_requests** – id, user_id, typ (dovolená, nemoc, lékař), datum od, datum do, důvod, stav, schválil (user_id)
