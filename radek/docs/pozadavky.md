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
- F11 – V aplikaci jsou 4 předpřipravené tratě: Lehká, Kaňon (střední), Průsmyk (těžká) a Monza. Nikdo je nemůže smazat ani upravit kromě administrátora.

### Trénink

- F12 – Uživatel založí trénink na zvolené trati a nastaví parametry: velikost populace (10–1000), počet neuronů ve skryté vrstvě (4–10), pravděpodobnost mutace a sílu mutace.
- F13 – Tlačítko „Trénuj N generací“ (N = 1 až 100). Server generace spočítá najednou a uloží je.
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
- F23 – Žebříček počítá jen časy spočítané serverem. Ze závodu proti AI posílá prohlížeč jen stisknuté klávesy (jedna číslice za krok). Server jízdu zopakuje stejnou fyzikou (`LapCheck`, `Car::step()`) a kolo uloží jen tehdy, když auto dojede do cíle přesně na poslední klávese. Nejlepší ověřené kolo každého řidiče ukazuje tabulka „Řidiči“ na stránce trati.

### Administrace

- F24 – Seznam uživatelů, možnost udělit/odebrat roli administrátora a smazat uživatele.
- F25 – Smazání libovolné tratě nebo tréninku (např. nevhodný název).

### Rozšíření po odevzdání

- F26 – Stránka „Moje tréninky“: seznam vlastních tréninků přes všechny tratě, přejmenování a smazání vlastního tréninku.
- F27 – 3D přehrávání generace se stejnými auty a drahami jako 2D: kamery TV, za autem, z kokpitu, vrtulník, celá trať a pohled shora, výběr sledovaného auta v pořadí, rychlost v km/h. Přepínač 2D/3D si prohlížeč pamatuje. Kolem trati stojí modely tribun, boxové zdi, bariér, plotů a obrubníků, rozmístěné podle tvaru tratě. Trať vede krajinou s kopci, stromy a horami, každá předpřipravená trať má vlastní krajinu (alpská louka, kaňon, zasněžený průsmyk, Toskánsko). Výšky jsou jen v 3D pohledu, simulace zůstává rovná. Auta v 3D kopírují sklon silnice, v zatáčkách se naklánějí a při zrychlení a brzdění houpou.
- F28 – Přihlášení přes Google (Laravel Socialite). První přihlášení založí účet, další ho najde podle Google ID. Účet se stejným potvrzeným e-mailem se propojí. Při prvním propojení přestane platit jeho původní heslo, protože registrace e-mail neověřuje a účet mohl založit někdo cizí. Bez nastavených klíčů se tlačítko nezobrazí.
- F29 – Honba za rekordem: nejrychlejší kolo ze všech tréninků trati je rekord trati. Stránka tréninku ho ukazuje jako fialového ducha, u sledovaného auta průběžně počítá ztrátu na rekord ve třech sektorech a graf „cesta k rekordu“ ukazuje nejlepší čas každé generace proti rekordu.
- F30 – Populace až 1000 aut: trénují všechna auta, přehrávka posílá do prohlížeče 30 nejlepších podrobně i s jejich původním číslem. Ostatní auta jedou v záznamu jako roj: server pošle jejich dráhu zředěnou (každý 3. bod, souřadnice na desetiny políčka), takže 1000 aut je asi 150 kB.
- F31 – Mozek a původ auta: pro libovolné auto server dopočítá, co síť při jízdě viděla a co udělala (vstupy, skrytá vrstva, výstupy), jak auto vzniklo (elita, potomek dvou rodičů, náhodné auto, přenos) a řadu jeho předků.
- F32 – Stránka trati jako výzva: 3D přehled trati, rekord, můj nejlepší čas a medaile (bronz = dojet do cíle, stříbro = do 1,5násobku rekordu, zlato = do 1,15násobku rekordu, rekord = vyrovnat nebo překonat rekord). Časy se všude zobrazují v sekundách (30 kroků simulace = 1 s).
- F33 – Jeden trénink na více tratích: trénink má rozpočet epoch (10–1000, epocha = jedna generace) a uživatel si u každého spuštění vybere, na které trati se utratí. Auta se mezi tratěmi stěhují jen mezi tréninky, populace pokračuje tam, kde skončila. Každá generace si pamatuje trať, na které trénovala; rekord trati se počítá jen z generací, které na ní trénovaly.
- F34 – Celkové skóre proti přeučení: po každé generaci projede její nejlepší auto všechny předpřipravené tratě. Za trať je 0–100 bodů (do 50 za ujetou část trati, v cíli 50 a až 50 dalších podle času), celkové skóre je průměr přes předpřipravené tratě. Auta naučená na jedné trati tak mají na ostatních málo bodů. Tabulka skóre je na stránce tréninku a každý řádek ukáže stejná auta na té trati.
- F35 – Laboratoř tréninku: při založení se dá zvolit aktivační funkce skryté vrstvy (tanh, ReLU, SiLU, sigmoid), způsob učení (genetický algoritmus, evoluční strategie bez křížení, náhodné hledání jako srovnání), křížení (rovnoměrné, jednobodové), skórovací funkce (vzdálenost a čas, jen vzdálenost, průměrná rychlost), počet elit (0–10), velikost turnaje (2–10) a útlum mutace (0,9–1, síla mutace se jím násobí po každé generaci). Výchozí hodnoty dávají stejný trénink jako před touto změnou. Gradientní metody (Adam, SGD) aplikace nenabízí, protože síť se neučí gradientem.
- F36 – Trať jednou čarou: v editoru stačí táhnout jednu čáru. Aplikace ji vyhladí a namaluje podle ní silnici se startem na začátku a cílem na konci; čára, která skončí u svého začátku, je okruh se zdí mezi startem a cílem. Kreslení po políčkách zůstává pod „Detaily“ a server trať kontroluje stejně jako dřív (F9).

## Nefunkční požadavky

### Architektura a kód

- N1 – Laravel MVC: modely Eloquent, controllery, Blade šablony. Výpočty (síť, evoluce, simulace) jsou v samostatných třídách v `app/Neuro`, controller je jen volá.
- N2 – Žádné ML knihovny ani Python. Neuronová síť i genetický algoritmus jsou napsané ručně, každá třída do cca 150 řádků.
- N3 – Simulace je deterministická: stejné váhy na stejné trati vždy dají stejnou jízdu. Díky tomu se jízdy nemusí ukládat, přehrávka se znovu spočítá z uložených vah.
- N4 – JavaScript bez frameworku, jen čisté JS soubory pro editor, přehrávání a závod.
- N5 – Kód, názvy a commity anglicky, rozhraní česky.

### Výkon

- N6 – Jedna generace 30 aut (max. 1500 kroků na auto) se spočítá do 2 s na notebooku, na kterém se aplikace předvádí.
- N7 – Požadavek „trénuj“ generace jen naplánuje (nejvýš 100 najednou, 1000 na trénink) a počítá je úloha ve frontě, takže žádný požadavek nepřekročí limit PHP na délku požadavku.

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
