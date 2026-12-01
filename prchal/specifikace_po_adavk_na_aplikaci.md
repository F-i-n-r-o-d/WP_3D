# Specifikace požadavků na aplikaci

**Verze dokumentu:** 1.0  
**Datum:** 1. prosince 2026  
**Stav:** Návrh (Draft)

---

## 1. Úvod

### 1.1 Účel dokumentu
Tento dokument definuje funkční a nefunkční požadavky na vyvíjenou softwarovou aplikaci (dále jen „Systém“). Slouží jako závazný podklad pro vývojový tým, testery, projektové manažery a zadavatele projektu.

### 1.2 Rozsah projektu
Cílem projektu je vytvořit moderní, bezpečnou a uživatelsky přívětivou webovou/mobilní aplikaci, která uživatelům umožní efektivně spravovat svá data, komunikovat a automatizovat klíčové procesy.

### 1.3 Uživatelské role
Systém rozlišuje následující základní role:
* **Neregistrovaný návštěvník:** Má přístup pouze k veřejným informacím a registračnímu/přihlašovacímu formuláři.
* **Běžný uživatel:** Registrovaný uživatel s přístupem ke standardním funkcím aplikace a správě vlastního profilu.
* **Administrátor:** Uživatel s nejvyššími oprávněními, který spravuje uživatelské účty, systémová nastavení a dohlíží na chod aplikace.

---

## 2. Funkční požadavky (FR)

Funkční požadavky popisují konkrétní chování systému, jeho funkce a reakce na vstupy uživatele. Každý požadavek má své unikátní ID a prioritu (Vysoká / Střední / Nízká).

### 2.1 Správa uživatelů a autentizace
* **FR-01 (Registrace uživatele) – Priorita: Vysoká**
  * Systém musí umožnit novým uživatelům registraci pomocí e-mailové adresy a hesla.
  * Po odeslání formuláře systém odešle ověřovací e-mail s aktivačním odkazem.
* **FR-02 (Přihlášení a odhlášení) – Priorita: Vysoká**
  * Registrovaný uživatel se může přihlásit pomocí e-mailu a hesla.
  * Systém musí podporovat bezpečné odhlášení uživatele a ukončení aktivní relace (session).
* **FR-03 (Obnova zapomenutého hesla) – Priorita: Střední**
  * Uživatel může požádat o resetování hesla zadáním svého registračního e-mailu. Systém mu zašle časově omezený odkaz pro nastavení nového hesla.
* **FR-04 (Správa uživatelského profilu) – Priorita: Střední**
  * Přihlášený uživatel může upravovat své osobní údaje (jméno, příjmení, profilovou fotografii) a měnit své heslo.

### 2.2 Hlavní funkcionalita aplikace (Core Business Logic)
* **FR-05 (Přehledový dashboard) – Priorita: Vysoká**
  * Po přihlášení se uživateli zobrazí hlavní nástěnka (dashboard) s klíčovými metrikami, posledními aktivitami a rychlými odkazy na hlavní akce.
* **FR-06 (Vytváření a správa záznamů – CRUD) – Priorita: Vysoká**
  * Uživatel musí mít možnost vytvářet nové záznamy (např. projekty, úkoly, objednávky) prostřednictvím validačního formuláře.
  * Uživatel může své záznamy prohlížet, upravovat a mazat (s potvrzovacím dialogem před smazáním).
* **FR-07 (Vyhledávání a filtrování) – Priorita: Střední**
  * Systém musí poskytovat fulltextové vyhledávání v záznamech.
  * Uživatel musí mít možnost filtrovat záznamy podle definovaných parametrů (např. datum vytvoření, stav, kategorie) a řadit je vzestupně i sestupně.
* **FR-08 (Export dat) – Priorita: Nízká**
  * Uživatel si může vyexportovat vyfiltrovaný seznam záznamů do formátů `.csv` a `.pdf`.

### 2.3 Notifikace a komunikace
* **FR-09 (Systémová upozornění v aplikaci) – Priorita: Střední**
  * Systém informuje uživatele o důležitých událostech (např. úspěšné uložení, chyba, blížící se termín) formou vizuálních notifikací (tzv. toast zpráv) a notifikačního centra.
* **FR-10 (E-mailové notifikace) – Priorita: Nízká**
  * Uživatel si může v nastavení zapnout/vypnout zasílání důležitých upozornění na svůj e-mail.

### 2.4 Administrace systému
* **FR-11 (Správa uživatelských účtů) – Priorita: Vysoká**
  * Administrátor vidí seznam všech registrovaných uživatelů, může jim měnit role, případně jejich účet dočasně zablokovat nebo smazat.
* **FR-12 (Auditní logy) – Priorita: Střední**
  * Systém automaticky zaznamenává kritické operace (přihlášení, změny práv, smazání dat) a administrátor má možnost tyto logy prohlížet.

---

## 3. Nefunkční požadavky (NFR)

Nefunkční požadavky definují kvalitativní parametry systému, jeho omezení, výkon a technologické standardy.

### 3.1 Výkon a škálovatelnost
* **NFR-01 (Doba odezvy)**
  * Běžné uživatelské akce (načtení stránky, uložení formuláře, vyhledávání) musí mít odezvu do **1,5 sekundy** při standardním zatížení.
* **NFR-02 (Souběžní uživatelé)**
  * Systém musí bez ztráty výkonu obsloužit minimálně **500 souběžně pracujících uživatelů**.
* **NFR-03 (Škálovatelnost)**
  * Architektura aplikace musí umožňovat horizontální škálování (přidávání dalších instancí serveru) v případě nárůstu počtu uživatelů.

### 3.2 Bezpečnost
* **NFR-04 (Šifrování komunikace)**
  * Veškerá komunikace mezi klientem a serverem musí probíhat výhradně přes zabezpečený protokol **HTTPS (TLS 1.3)**.
* **NFR-05 (Ukládání hesel)**
  * Uživatelská hesla nesmí být nikdy ukládána v čitelné podobě; musí být hashována pomocí moderních kryptografických algoritmů (např. *bcrypt* nebo *Argon2*).
* **NFR-06 (Ochrana proti útokům)**
  * Aplikace musí být zabezpečena proti běžným webovým zranitelnostem dle standardu **OWASP Top 10** (zejména SQL Injection, XSS, CSRF).
* **NFR-07 (Ochrana osobních údajů)**
  * Zpracování osobních údajů musí být plně v souladu s nařízením **GDPR** (právo na výmaz, export dat, souhlas se zpracováním).

### 3.3 Dostupnost a spolehlivost
* **NFR-08 (Dostupnost systému – SLA)**
  * Systém musí být dostupný minimálně **99,5 % času** v měsíci (mimo předem plánované servisní odstávky).
* **NFR-09 (Zálohování a obnova dat)**
  * Databáze musí být automaticky zálohována každých **24 hodin** na geograficky oddělené úložiště.
  * Doba obnovy systému po havárii (RTO) nesmí přesáhnout **4 hodiny**.

### 3.4 Použitelnost a přístupnost (UX/UI)
* **NFR-10 (Responzivní design)**
  * Uživatelské rozhraní musí být plně responzivní a optimalizované pro stolní počítače, tablety i mobilní telefony (rozlišení od 360 px šířky).
* **NFR-11 (Podpora prohlížečů)**
  * Aplikace musí korektně fungovat v posledních dvou hlavních verzích prohlížečů Google Chrome, Mozilla Firefox, Apple Safari a Microsoft Edge.
* **NFR-12 (Přístupnost)**
  * Rozhraní by mělo splňovat základní pravidla přístupnosti dle standardu **WCAG 2.1 úrovně AA** (dostatečný kontrast barev, podpora ovládání klávesnicí).

### 3.5 Udržovatelnost a provoz
* **NFR-13 (Kvalita kódu a dokumentace)**
  * Zdrojový kód musí dodržovat standardy čistého kódu (Clean Code) a být pokryt automatizovanými unit testy minimálně ze **70 %** v kritických částech aplikace.
* **NFR-14 (Monitorování a logování chyb)**
  * Systém musí být napojen na monitorovací nástroj, který v reálném čase zaznamenává pády aplikace a kritické chyby a odesílá upozornění vývojovému týmu.