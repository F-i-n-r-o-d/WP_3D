**<u>1) Funkční požadavky</u>**

- Uživatel se může zaregistrovat (jméno, e-mail, heslo).
- Uživatel se může přihlásit a odhlásit.
- Přihlášený uživatel může vytvořit úkol (název, popis, termín).
- Uživatel vidí seznam svých úkolů.
- Uživatel může úkol upravit a smazat.
- Uživatel může měnit stav úkolu: chci udělat / dělám / hotovo.
- Uživatel vidí jen své vlastní úkoly.
- Aplikace kontroluje vstupy (např. název nesmí být prázdný) a zobrazí chybovou hlášku.

**<u>2) Nefunkční požadavky</u>**

- Aplikace je napsaná v Laravelu podle architektury MVC.
- Data se ukládají do SQLite databáze.
- Registrace a přihlášení jsou řešeny pomocí Laravel Breeze.
- Hesla jsou uložena zahashovaná.
- Nepřihlášený uživatel se nedostane na stránky s úkoly.
- Ovládání je jednoduché a přehledné.
- Aplikace funguje v běžných prohlížečích (Chrome, Firefox, Edge).
- Zdrojový kód je na GitHubu ve složce pojmenované podle příjmení, s průběžnými commity a PR.
