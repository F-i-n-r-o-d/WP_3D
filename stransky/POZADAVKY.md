Moje knihovna: požadavky

Funkční požadavky

Registrace a přihlášení
FR-01 Host se může zaregistrovat zadáním jména, e-mailu a hesla (heslo se zadává dvakrát).
FR-02 E-mail musí mít platný formát a být v systému unikátní; heslo musí mít alespoň 6 znaků.
FR-03 Po registraci je uživatel automaticky přihlášen a přesměrován na seznam knih.
FR-04 Registrovaný uživatel se může přihlásit e-mailem a heslem; při chybných údajích se zobrazí chybová zpráva.
FR-05 Přihlášený uživatel se může odhlásit.
FR-06 Nepřihlášený návštěvník je při pokusu o přístup ke knihám přesměrován na přihlášení; přihlášený uživatel nemá přístup na registraci a přihlášení.

Správa knih
FR-07 Uživatel vidí seznam svých knih (název, autor, rok, stav).
FR-08 Uživatel může přidat knihu; povinné jsou název, autor a stav, rok vydání je nepovinný.
FR-09 Stav knihy je jedna z hodnot: Chci číst, Čtu, Přečteno (výchozí je Chci číst).
FR-10 Uživatel může upravit svou knihu.
FR-11 Uživatel může smazat svou knihu po potvrzení.
FR-12 Uživatel vidí, upravuje a maže pouze své knihy; přístup k cizím knihám je zamítnut (chyba 403).
FR-13 Při neplatném vstupu se formulář zobrazí znovu s chybovými hláškami a zachovanými hodnotami.
FR-14 Po přidání, úpravě a smazání knihy se zobrazí potvrzující zpráva.

Nefunkční požadavky

Architektura a kód
NFR-01 Aplikace je postavena na frameworku Laravel a dodržuje architekturu MVC.
NFR-02 Validace vstupů probíhá na straně serveru.
NFR-03 Práce s databází probíhá přes Eloquent ORM; struktura databáze je spravována migracemi.
NFR-04 Opakující se části šablon (layout, formulář) jsou sdíleny.

Bezpečnost
NFR-05 Hesla se ukládají pouze hashovaná.
NFR-06 Formuláře jsou chráněny proti CSRF a výstup v šablonách je escapován (ochrana proti XSS).
NFR-07 Po přihlášení se obnovuje ID relace a při odhlášení se relace zneplatní.
NFR-08 Soubor .env není součástí repozitáře.

Použitelnost a výkon
NFR-09 Uživatelské rozhraní je v češtině a funguje v aktuálních prohlížečích.
NFR-10 Chybové a potvrzující zprávy jsou srozumitelné a zobrazují se u příslušných polí.
NFR-11 Běžná stránka se při lokálním provozu načte do 1 sekundy.
NFR-12 Při smazání uživatele se smažou i všechny jeho knihy.

Provoz a správa projektu
NFR-13 Aplikaci lze spustit příkazy composer install, php artisan key:generate, php artisan migrate a php artisan serve (výchozí databáze SQLite).
NFR-14 Projekt je nahrán na GitHub ve složce pojmenované příjmením autora a obsahuje README a .env.example.
NFR-15 Vývoj probíhá v průběžných commitech; každá ucelená funkce vzniká ve vlastní větvi a do main se začleňuje přes pull request.