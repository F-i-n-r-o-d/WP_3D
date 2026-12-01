# Specifikace požadavků na aplikaci: Správa domácích mazlíčků a majitelů (MVP)

**Verze dokumentu:** 1.3 (Odlehčená verze do 500 řádků kódu)  
**Datum:** 1. prosince 2026  

## 1. Základní přehled

Tento dokument popisuje základní požadavky na jednoduchou aplikaci pro digitalizaci záznamů o domácích mazlíčcích a jejich majitelích. Cílem je vytvořit přehledný a lehký systém, který nahradí papírovou evidenci a umožní rychlé vyhledávání a správu základních údajů.

### Kdo bude aplikaci používat?

* **Pracovník (Uživatel):** Přihlášený uživatel, který spravuje databázi – prohlíží, vyhledává, přidává, upravuje a maže záznamy o majitelích a zvířatech.

## 2. Co má aplikace umět (Funkční požadavky)

### 2.1 Přihlášení do systému

* **Základní přihlášení:** Pracovník se do aplikace přihlásí pomocí uživatelského jména (nebo e-mailu) a hesla, aby k záznamům neměl přístup nikdo cizí.
* **Odhlášení:** Možnost bezpečně ukončit práci v aplikaci.

### 2.2 Evidence majitelů

* **Vytvoření a úprava majitele:** Možnost zapsat a upravit základní kontaktní údaje majitele (jméno, příjmení, telefon, e-mail, adresa).
* **Smazání majitele:** Odstranění záznamu majitele (pokud nemá přiřazené žádné zvíře, případně se záznam smaže včetně jeho zvířat).

### 2.3 Evidence domácích mazlíčků

* **Karta zvířete:** Možnost založit a upravit záznam o zvířeti se základními údaji (jméno, druh – např. pes, kočka, plemeno, datum narození, číslo čipu).
* **Textová poznámka:** Jednoduché textové pole pro důležité informace (např. alergie, očkování, chování).
* **Přiřazení k majiteli:** Každý mazlíček je v databázi propojen s konkrétním majitelem (výběr majitele ze seznamu při zakládání nebo úpravě karty zvířete).
* **Smazání záznamu:** Možnost odstranit kartu zvířete z evidence.

### 2.4 Přehled a vyhledávání

* **Hlavní tabulka záznamů:** Přehledný výpis všech evidovaných zvířat včetně jména jejich majitele a kontaktního telefonu.
* **Rychlé vyhledávání:** Jedno vyhledávací pole, které okamžitě vyfiltruje záznamy podle jména zvířete, čísla čipu nebo jména majitele.

## 3. Jak má aplikace fungovat (Nefunkční požadavky)

### 3.1 Jednoduchost a přehlednost

* **Vše na jednom místě:** Aplikace bude mít jednoduché rozhraní (hlavní přehled s tabulkou, vyhledáváním a sdíleným formulářem pro přidání i úpravu záznamu).
* **Snadné ovládání:** Uživatel se v aplikaci zorientuje okamžitě bez potřeby manuálu.

### 3.2 Rychlost a spolehlivost

* **Okamžitá odezva:** Vyhledávání a ukládání záznamů do lokální databáze (např. SQLite / MySQL) musí proběhnout prakticky okamžitě (do 1 sekundy).
* **Kontrola vstupů:** Aplikace nepovolí uložit záznam bez vyplnění povinných údajů (jméno majitele, jméno zvířete).

### 3.3 Základní bezpečnost

* **Ochrana přístupu:** Bez přihlášení nelze prohlížet ani upravovat žádná data.
* **Zabezpečené heslo:** Přihlašovací heslo v systému není uloženo v čitelné podobě, ale jako bezpečný otisk (hash).
