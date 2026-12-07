# Neuroauta – požadavky

Autor: Tomáš Radek
Předmět: WP_3D
Technologie: PHP, Laravel (MVC), SQLite, JavaScript (canvas)

## O čem to je

Webová aplikace, kde se autíčka sama učí jezdit po trati. Uživatel si nakreslí trať, pustí trénink a sleduje, jak se z aut, která na začátku narážejí do zdi hned po startu, po pár desítkách generací stanou auta, která dojedou do cíle.

Každé auto má malou neuronovou síť. Vstupem je pět „paprsků“, které měří vzdálenost ke kraji trati, a aktuální rychlost. Výstupem je zatáčení a plyn. Síť se neučí klasicky přes gradient, ale evolucí: nejlepší auta z generace se zkříží, trochu se zmutují a vznikne další generace.

Celé učení i fyzika běží v PHP na serveru. JavaScript jen kreslí trať a přehrává jízdy, které server spočítal. Bez Pythonu a bez ML knihoven.

## Role

| Role | Co může |
|------|---------|
| Nepřihlášený | Vidí úvodní stránku, veřejné tratě a žebříček. Může se registrovat a přihlásit. |
| Uživatel | Kreslí vlastní tratě, trénuje na nich i na veřejných tratích, závodí proti svému nejlepšímu autu. |
| Administrátor | Navíc maže cizí tratě a tréninky a spravuje uživatele. |

## Funkční požadavky

### Účty

- F1 – Registrace jménem, e-mailem a heslem (heslo dvakrát, min. 8 znaků).
- F2 – Přihlášení e-mailem a heslem, odhlášení.
- F3 – Nový účet je vždy obyčejný uživatel. Administrátora vytvoří seeder nebo jiný administrátor.
- F4 – Při špatném přihlášení se ukáže jedna obecná hláška (neprozrazuje, jestli e-mail existuje).
- F5 – Vlastní implementace přes Laravel `Auth`, bez Breeze/Jetstreamu.

### Tratě

- F6 – Editor tratě na canvasu. Kreslí se štětcem jako od ruky, tah se přichytí k jemné mřížce (cca 160 × 100 políček).
- F7 – Typy políček: silnice, tráva (mimo trať, auto vypadne), bláto (auto zpomalí na polovinu), led (auto hůř zatáčí), voda (auto vypadne) a most (silnice přes vodu).
- F8 – Na trati musí být právě jeden start se směrem a aspoň jedno cílové políčko.
- F9 – Před uložením server zkontroluje, že se ze startu dá po sjízdných políčkách dojet do cíle. Jinak trať neuloží a řekne proč.
- F10 – Trať má název a příznak veřejná / soukromá. Majitel ji může upravit a smazat.
- F11 – V aplikaci jsou 4 předpřipravené tratě: lehká, střední, těžká a Monza. Nikdo je nemůže smazat ani upravit kromě administrátora.

### Trénink

- F12 – Uživatel založí trénink na zvolené trati a nastaví parametry: velikost populace (10–50), počet neuronů ve skryté vrstvě (4–10), pravděpodobnost mutace a sílu mutace.
- F13 – Tlačítko „Trénuj N generací“ (N = 1 až 10). Server generace spočítá najednou a uloží je.
- F14 – Ke každé generaci se uloží váhy všech aut, nejlepší a průměrné skóre, počet aut v cíli a nejlepší čas.
- F15 – Pokračování v tréninku: otevřu starší trénink a trénuju dál od poslední generace.
- F16 – Přenos na jinou trať: z nejlepšího auta jednoho tréninku založím nový trénink na jiné trati.
- F17 – Předtrénovaný model: aplikace obsahuje už natrénovaný model z lehké trati, ze kterého jde začít místo náhodných vah.

### Přehrávání a zábava

- F18 – Přehrání generace: na canvasu jedou všechna auta generace najednou, nejlepší je zvýrazněné.
- F19 – Posuvník přes generace, aby šlo porovnat generaci 1 s generací 40.
- F20 – Graf nejlepšího a průměrného skóre přes generace. Na jednom grafu jde porovnat víc tréninků stejné trati.
- F21 – Závod proti AI: uživatel řídí šipkami vlastní auto proti přehrávce nejlepšího auta.
- F22 – Žebříček pro každou předpřipravenou trať: nejrychlejší auto každého uživatele, které dojelo do cíle.
- F23 – Žebříček počítá jen časy spočítané serverem. Čas ze závodu proti AI se ukáže uživateli, ale do žebříčku nejde.

### Administrace

- F24 – Seznam uživatelů, možnost udělit/odebrat roli administrátora a smazat uživatele.
- F25 – Smazání libovolné tratě nebo tréninku (např. nevhodný název).

## Nefunkční požadavky

### Architektura a kód

- N1 – Laravel MVC: modely Eloquent, controllery, Blade šablony. Výpočty (síť, evoluce, simulace) jsou v samostatných třídách v `app/Neuro`, controller je jen volá.
- N2 – Žádné ML knihovny ani Python. Neuronová síť i genetický algoritmus jsou napsané ručně, každá třída do cca 150 řádků.
- N3 – Simulace je deterministická: stejné váhy na stejné trati vždy dají stejnou jízdu. Díky tomu se jízdy nemusí ukládat, přehrávka se znovu spočítá z uložených vah.
- N4 – JavaScript bez frameworku, jen čisté JS soubory pro editor, přehrávání a závod.
- N5 – Kód, názvy a commity anglicky, rozhraní česky.

### Výkon

- N6 – Jedna generace 30 aut (max. 1500 kroků na auto) se spočítá do 2 s na notebooku, na kterém se aplikace předvádí.
- N7 – Jeden požadavek „trénuj“ spočítá nejvýš 10 generací, aby nepřekročil limit PHP na délku požadavku.

### Bezpečnost

- N8 – Hesla hashovaná (bcrypt přes `Hash`), CSRF token ve všech formulářích.
- N9 – Všechny vstupy se validují na serveru (Form Requesty), i data tratě z canvasu.
- N10 – Upravovat a mazat jde jen vlastní tratě a tréninky (kromě administrátora). Kontrola na serveru, ne jen skrytím tlačítka.

### Použitelnost

- N11 – Editor a závod jsou pro počítač (myš, klávesnice), šířka od 1024 px. Seznamy, žebříček a přehrávání jdou otevřít i na telefonu.
- N12 – Funguje v aktuálním Chrome a Firefoxu.

### Testy a odevzdání

- N13 – Unit testy na síť, evoluci, kontrolu tratě a simulaci. Feature testy na přihlášení a práva k tratím.
- N14 – Práce průběžně v menších commitech a několika Pull Requestech, ne jeden velký commit na konci.
- N15 – Finální PR hotový před první hodinou po vánočních prázdninách.
- N16 – README popisuje, jak aplikaci spustit (`composer install`, migrace, seed).

## Co v projektu nebude

- Učení přes backpropagation (nemáme „správné“ řízení, ze kterého by se síť učila).
- Trénink na pozadí přes fronty. Trénuje se jen na kliknutí.
- Okruhy na víc kol. Trať vede ze startu do cíle.
- Multiplayer v reálném čase.
