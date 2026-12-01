# Specifikace požadavků – Evidence autoservisu

## 1. Funkční (aktivní) požadavky

### 1.1 Uživatelské účty a přístup
* **Registrace uživatele:** Možnost vytvořit nový uživatelský účet (jméno, e-mail, heslo).
* **Přihlášení a odhlášení:** Přístup k datům aplikace je povolen pouze přihlášeným uživatelům.

### 1.2 Správa zákazníků
* **Přehled a detail:** Zobrazení seznamu všech klientů a detailu konkrétního zákazníka včetně seznamu jeho vozidel.
* **Evidence (CRUD):** Přidávání, úprava a mazání zákazníků (jméno a příjmení, telefonní číslo, volitelně e-mail) s kontrolou povinných údajů.

### 1.3 Správa vozidel
* **Přehled a servisní historie:** Seznam všech evidovaných vozidel s přiřazeným majitelem a zobrazení historie všech oprav u konkrétního vozu.
* **Evidence (CRUD):** Přidávání, úprava a mazání vozidel (SPZ, značka a model, výběr majitele ze seznamu) s kontrolou unikátnosti SPZ.

### 1.4 Správa servisních zakázek (oprav)
* **Přehled zakázek (Dashboard):** Hlavní obrazovka zobrazující aktuálně rozpracovaná vozidla na dílně a historii dokončených zakázek.
* **Založení a úprava zakázky:** Vytvoření nové opravy pro vybrané vozidlo (popis závady/práce, předběžná cena, datum přijetí) a možnost její pozdější editace.
* **Změna stavu zakázky:** Možnost označit rozpracovanou zakázku jako dokončenou (*V opravě* → *Hotovo*) a zadat finální cenu.

### 1.5 Vyhledávání a přehledy
* **Filtrování a vyhledávání:** Rychlé vyhledání vozidla podle SPZ nebo zákazníka podle jména a filtrování zakázek podle stavu.
* **Základní statistiky:** Zobrazení počtu aut aktuálně v opravě, počtu dokončených zakázek a celkového součtu tržeb.

---

## 2. Nefunkční (neaktivní) požadavky

* **Zabezpečení:** Hesla uživatelů jsou v databázi uložena v šifrované (hashované) podobě, aplikace chrání formuláře proti neoprávněným požadavkům a ověřuje veškeré uživatelské vstupy.
* **Rychlost a použitelnost:** Odezva stránek je plynulá a uživatelské rozhraní je přehledné a intuitivní.
