# Habit Tracker – požadavky

**Technologie:** Laravel, MySQL, Blade

---

## Funkční požadavky

### Uživatelé
- **FR-01** Uživatel se může zaregistrovat (jméno, e-mail, heslo).
- **FR-02** Uživatel se může přihlásit a odhlásit.

### Návyky
- **FR-03** Uživatel může vytvořit nový návyk (název, popis).
- **FR-04** Uživatel vidí seznam svých návyků.
- **FR-05** Uživatel může návyk upravit.
- **FR-06** Uživatel může návyk smazat.

### Plnění návyků
- **FR-07** Uživatel může označit návyk jako splněný pro dnešní den.
- **FR-08** Uživatel může označení splnění zrušit.
- **FR-09** Návyk lze za jeden den splnit pouze jednou.
- **FR-10** Uživatel vidí u každého návyku, zda je dnes splněný.
- **FR-11** Uživatel vidí u každého návyku počet splnění v řadě (streak).

---

## Nefunkční požadavky

- **NFR-01** Aplikace je postavena na frameworku Laravel podle architektury MVC.
- **NFR-02** Hesla jsou ukládána hashovaně (výchozí chování Laravelu).
- **NFR-03** Každý uživatel vidí a upravuje pouze své vlastní návyky.
- **NFR-04** Vstupy z formulářů jsou validovány na straně serveru.
- **NFR-05** Formuláře jsou chráněny proti CSRF.
- **NFR-06** Struktura databáze je vytvořena pomocí migrací.
- **NFR-07** Rozhraní je přehledné a použitelné i na mobilu (responzivní design).
- **NFR-08** Stránky se načítají do 2 sekund.
