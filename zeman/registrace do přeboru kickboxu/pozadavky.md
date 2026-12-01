# Specifikace požadavků na aplikaci: Registrace do přeboru kickboxu

## 1. Základní přehled

Tento dokument popisuje základní požadavky na jednoduchou webovou aplikaci pro evidenci a registraci závodníků na přebor v kickboxu. Cílem je vytvořit přehledný a lehký systém, který nahradí ruční přihlašování přes e-mail nebo papírové formuláře a umožní snadné rozdělení bojovníků do kategorií, tvorbu časového harmonogramu a přiřazování zápasů.

### Kdo bude aplikaci používat?

- **Trenér / Závodník (Uživatel):** Registrovaný uživatel, který spravuje informace o svém klubu, přihlašuje své závodníky na přebor a sleduje jejich zařazení a zápasy.
- **Organizátor (Administrátor):** Správce turnaje, který potvrzuje registrace, nastavuje časové rozdělení akce a skládá jednotlivé zápasové dvojice.

## 2. Co má aplikace umět (Funkční požadavky)

### 2.1 Jednoduchá registrace a přihlášení

- **Registrace účtu:** Nový uživatel si může založit účet zadáním jména, e-mailu a hesla.
- **Základní přihlášení:** Uživatel i organizátor se do aplikace přihlašují pomocí e-mailu a hesla.
- **Odhlášení:** Možnost bezpečně ukončit práci v aplikaci.

### 2.2 Informace o klubu

- **Karta klubu:** Přihlášený uživatel vyplní a upraví základní údaje o svém domovském klubu (název klubu, město, jméno hlavního trenéra).
- **Propojení se závodníky:** Každý registrovaný závodník je automaticky přiřazen pod klub uživatele, který ho přihlásil.

### 2.3 Registrace závodníků a rozdělení do kategorií

- **Karta závodníka:** Možnost přihlásit závodníka zadáním jména, příjmení, věku (nebo data narození), pohlaví a aktuální váhy v kg.
- **Věkové a váhové kategorie:** Aplikace na základě věku a váhy závodníka automaticky zařadí do příslušné kategorie.
- **Správa přihlášek:** Uživatel vidí přehled svých přihlášených závodníků a může jejich údaje upravit nebo přihlášku smazat.

### 2.4 Časové rozdělení a přidělení zápasů

- **Časový harmonogram:** Přehledný rozpis dne, který může organizátor snadno upravovat.
- **Přidělení zápasů:** Organizátor vybere dva závodníky ze stejné kategorie a vytvoří mezi nimi zápas včetně přiřazení zápasiště a orientačního času.
- **Přehled pro závodníky:** Všichni uživatelé vidí seznam kategorií, časový harmonogram a rozpis přidělených zápasů.

## 3. Jak má aplikace fungovat (Nefunkční požadavky)

### 3.1 Jednoduchost a přehlednost

- **Vše na jednom místě:** Aplikace bude mít čisté a srozumitelné rozhraní v češtině (přehledné tabulky a jednoduché formuláře bez zbytečných složitostí).
- **Responzivní vzhled:** Rozpis zápasů a časové rozdělení půjde pohodlně přečíst i na mobilním telefonu přímo v hale.

### 3.2 Technologie, rychlost a spolehlivost

- **Framework Laravel:** Aplikace bude postavena na architektuře MVC (modely, kontrolery, Blade šablony) s využitím databázových migrací.
- **Okamžitá odezva:** Načítání seznamů, filtrování kategorií a ukládání registrací do databáze proběhne do 1 sekundy.
- **Kontrola vstupů:** Serverová validace v Laravelu nepovolí uložit závodníka bez vyplnění povinných údajů (jméno, věk, váha, klub).

### 3.3 Základní bezpečnost

- **Ochrana přístupu:** Přihlašování a správa rolí (běžný uživatel vs. organizátor) budou řešeny pomocí vestavěného autentizačního systému a middleware v Laravelu.
- **Ochrana cizích dat:** Uživatel může upravovat a mazat pouze údaje svého klubu a svých závodníků.
- **Zabezpečené heslo:** Hesla se do databáze ukládají výhradně jako bezpečný otisk (hash přes `bcrypt`), nikdy v čitelné podobě.