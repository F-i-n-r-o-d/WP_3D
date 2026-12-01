# Přijdu! – požadavky na aplikaci

**Autor:** Jiří Licek · **Předmět:** Webové projekty · **Technologie:** Laravel

## 1. O aplikaci

**Přijdu!** je webová aplikace pro plánování akcí, ve které dané slovo něco stojí. Uživatelé vytvářejí akce (sport, výlet, deskovky, party) a přihlašují se na akce ostatních. Běžné plánovačky trpí tím, že se lidé přihlásí a pak nepřijdou. Přijdu! to řeší **kauci ve virtuální měně SLOVO (SLV)**: kdo přijde, dostane kauci zpět, kdo nepřijde, o ni přijde a rozdělí se mezi ty, kteří dorazili. Akce se navíc uskuteční, jen když se sejde **minimální počet lidí**. Všechny pohyby tokenů se zapisují do **vlastního řetězce bloků (mini blockchain)**, jehož neporušenost lze kdykoli ověřit.

**Jak to funguje:**
1. Po registraci dostane uživatel do peněženky 100 SLV.
2. Autor vytvoří akci s kapacitou, minimem lidí, uzávěrkou a kaucí.
3. Přihláškou se kauce zamkne; do uzávěrky se lze odhlásit a kauci získat zpět.
4. Po uzávěrce se akce potvrdí, nebo se při nedostatku lidí zruší a kauce se vrátí.
5. Na místě účastník zadá check-in kód od autora.
6. Po akci přítomní dostanou kauci zpět i s podílem z kaucí nepřítomných.

## 2. Role

| Role | Popis |
|---|---|
| Host | Nepřihlášený návštěvník. Vidí seznam akcí a jejich veřejné údaje. |
| Uživatel | Registrovaný. Vytváří akce, přihlašuje se na akce, má peněženku SLV. |
| Admin | Spravuje uživatele, všechny akce a dohlíží na řetězec transakcí. |

## 3. Funkční požadavky

Priorita: **M** = musí, **S** = mělo by, **C** = může (bonus).

| ID | Požadavek | Priorita |
|---|---|---|
| FR-01 | Registrace, přihlášení, odhlášení a obnova hesla. | M |
| FR-02 | Seznam nadcházejících akcí se stránkováním, hledáním a stavem akce (čeká na lidi / potvrzená / zrušená / proběhla). | M |
| FR-03 | Detail akce: popis, datum, místo, kapacita, obsazenost, výše kauce, ukazatel „chybí ještě X lidí“. | M |
| FR-04 | Uživatel vytváří, upravuje a maže své akce (název, popis, místo, začátek, kapacita, minimum lidí, uzávěrka, kauce 0–50 SLV). | M |
| FR-05 | Přihlášení na akci zamkne kauci; odhlášení do uzávěrky ji vrátí. Nelze se přihlásit na plnou, vlastní, zrušenou nebo proběhlou akci ani bez dostatku SLV. | M |
| FR-06 | Když se do uzávěrky nesejde minimum lidí, akce se automaticky zruší a všem se vrátí kauce; jinak se potvrdí. | M |
| FR-07 | Check-in: autor na akci zobrazí krátký kód, účastník ho zadá a potvrdí tím svou účast. | M |
| FR-08 | Po skončení akce: přítomným se vrátí kauce, kauce nepřítomných se rovným dílem rozdělí mezi přítomné. Pokud nepřišel nikdo, kauce propadnou systému. | M |
| FR-09 | Peněženka: nový uživatel dostane 100 SLV, vidí zůstatek, svou adresu a historii transakcí. | M |
| FR-10 | Každá transakce je blok s hashem (SHA-256) předchozího bloku. Stránka „Průzkumník řetězce“ zobrazí bloky a tlačítkem ověří neporušenost řetězce, případně ukáže, kde byl změněn. | M |
| FR-11 | Stránky „Moje akce“ a „Moje přihlášky“. | M |
| FR-12 | Admin: správa uživatelů (role, blokace) a mazání libovolné akce. | M |
| FR-13 | Tajná akce: autor může skrýt program a místo; program se odhalí po naplnění minima, místo jen přihlášeným 2 hodiny před začátkem. Odpočet do odhalení. | S |
| FR-14 | Profil a žebříček: procento účasti, zůstatek SLV, odznaky (např. „Spolehlivý“, „Organizátor“). | S |
| FR-15 | Posílání SLV jinému uživateli (např. dýško organizátorovi). | S |
| FR-16 | Obchod odměn: uživatel smění SLV za virtuální předměty (rámeček profilu, zvýraznění akce, odznak) nebo za slevové kupony partnerů. Po nákupu dostane unikátní kód kuponu. | S |
| FR-17 | Admin spravuje partnery a odměny (název, cena v SLV, počet kusů, platnost) a vidí přehled uplatněných kuponů. | S |
| FR-18 | Skupinový chat akce: přihlášení účastníci a autor si v detailu akce píšou zprávy; zprávy se zobrazují v reálném čase. | S |
| FR-19 | „Teď hned“ akce: rychlá akce na nejbližší hodiny, zobrazená nahoře s odpočtem. | C |
| FR-20 | Soukromé zprávy mezi uživateli (seznam konverzací, počet nepřečtených, možnost uživatele zablokovat). | C |
| FR-21 | Převod SLV na skutečný ERC-20 token na testovací síti Sepolia a zobrazení v MetaMasku. | C |

## 4. Nefunkční požadavky

| ID | Oblast | Požadavek |
|---|---|---|
| NFR-01 | Bezpečnost | Hesla hashovaná (bcrypt), ochrana proti CSRF, XSS a SQL injection, kontrola oprávnění u každé akce (Policies). |
| NFR-02 | Integrita dat | Kapacitu ani zůstatek nelze přečerpat ani při současných požadavcích (DB transakce se zámkem). Řetězec bloků je jen pro přidávání, změna se pozná při ověření. |
| NFR-03 | Spolehlivost | Vyhodnocení uzávěrek a konců akcí běží automaticky (plánovaná úloha Laravel Scheduler). |
| NFR-04 | Použitelnost | Rozhraní v češtině, srozumitelné chybové hlášky, responzivní design pro mobil i počítač. |
| NFR-05 | Výkon | Stránka se načte do 2 s při 1000 akcích; seznamy se stránkují. |
| NFR-06 | Kompatibilita | Funguje v aktuálních verzích Chrome, Firefox a Edge; běží na PHP 8.3+ (technologie viz kap. 6). |
| NFR-07 | Udržovatelnost | Architektura MVC, migrace a seedery s ukázkovými daty, kód v Gitu, základní automatické testy (kauce, kapacita, řetězec). |
| NFR-08 | Právní omezení | SLV nemá reálnou hodnotu, nelze ho koupit ani směnit za peníze, jen za odměny v aplikaci. Případný token na testnetu je také bez hodnoty. |

## 5. Obchodní model

SLV se dá jen **získat** (účastí na akcích), nikdy koupit za peníze. Díky tomu zůstává bez reálné hodnoty. Aplikace vydělává jinak:

| Zdroj příjmu | Popis |
|---|---|
| Partneři | Kavárny, sportoviště a obchody platí za umístění svých slev v obchodě odměn. Získají tím spolehlivé zákazníky, kteří na akce opravdu chodí. |
| Sponzorované akce | Partner zaplatí za zvýraznění své akce (např. turnaj v herně) na hlavní stránce. |
| Přijdu! Pro | Měsíční předplatné pro organizátory: větší kapacita, statistiky účasti, export účastníků, vlastní vzhled akce. |

## 6. Použité technologie

| Oblast | Technologie |
|---|---|
| Backend | PHP 8.3+, Laravel v aktuální verzi (Eloquent ORM, Policies, Form Requests, Scheduler) |
| Přihlašování | Laravel Breeze nebo oficiální starter kit Laravelu (registrace, přihlášení, obnova hesla) |
| Frontend | Blade šablony, Tailwind CSS, Alpine.js (odpočty, interaktivní prvky), Vite |
| Databáze | SQLite (vývoj), volitelně MySQL |
| Mini blockchain | vlastní řešení v PHP, hash SHA-256 (`hash('sha256', …)`) |
| Testy | PHPUnit / Pest (feature testy) |
| Vývojové prostředí | Laravel Herd, Composer, Node.js + npm, VS Code, Git + GitHub |
| Chat v reálném čase | Laravel Reverb (WebSockets) + Laravel Echo; záložně pravidelné načítání (polling) |
| Bonus (FR-21) | Solidity + OpenZeppelin ERC-20, Remix IDE, síť Sepolia, MetaMask, ethers.js |

## 7. Mimo rozsah

Skutečné platby (předplatné Pro a platby partnerů jsou jen popsaný model, v aplikaci se neimplementují), ostrá kryptoměnová síť, e-mailová a push oznámení, mobilní aplikace.
