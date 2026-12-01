# Evidence výdajů – požadavky

Webová aplikace v Laravelu pro evidenci osobních výdajů.

## Funkční požadavky

| ID | Požadavek |
|----|-----------|
| F1 | Uživatel se může zaregistrovat, přihlásit a odhlásit. 
| F2 | Uživatel může přidat výdaj s částkou, kategorií, datem a poznámkou. 
| F3 | Uživatel může výdaj upravit a smazat. 
| F4 | Uživatel může nahrát fotku účtenky, ze které systém přečte částku (a případně datum) a předvyplní formulář. 
| F5 | Uživatel může předvyplněné údaje z účtenky před uložením opravit. 
| F6 | Kategorie mohou mít podkategorie (např. Jídlo → chléb, pečivo, maso; Doprava → MHD, benzín). 
| F7 | Výdaj se přiřazuje ke kategorii, volitelně i k její podkategorii. 
| F8 | Uživatel si může přidávat, upravovat a mazat vlastní kategorie i podkategorie. 
| F9 | Uživatel vidí seznam svých výdajů seřazený podle data. 
| F10 | Seznam lze filtrovat podle kategorie, podkategorie a období (měsíc, rok). 
| F11 | Systém zobrazí součet výdajů za vybraný měsíc a rok. 
| F12 | Systém zobrazí součty podle kategorií a jejich podkategorií (např. jednoduchý graf). 
| F13 | Uživatel vidí pouze své vlastní výdaje. 

## Nefunkční požadavky

| ID | Požadavek |
|----|-----------|
| N1 | Aplikace je postavená na Laravelu a běží lokálně s databází SQLite; přechod na MySQL je možný pouze změnou konfigurace. 
| N2 | Hesla jsou uložena zahashovaná, formuláře jsou chráněné proti CSRF. 
| N3 | Všechny vstupy se validují (částka > 0, platné datum, povinná kategorie). 
| N4 | Nahrát lze pouze obrázky (JPG, PNG) do velikosti 5 MB. 
| N5 | Rozhraní je responzivní a použitelné na mobilu (focení účtenek). 
| N6 | Stránky se načítají do 2 sekund. 
| N7 | Rozhraní je v češtině, částky v Kč. 
| N8 | Kód je čitelný a dodržuje konvence Laravelu (MVC, migrace, Eloquent). 
