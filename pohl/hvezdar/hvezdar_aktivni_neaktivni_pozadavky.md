# Pod hvězdami

## Funkční požadavky

### Správa uživatelů a oprávnění
* **Autentizace:** Uživatel se může zaregistrovat, přihlásit a spravovat svůj profil.
* **Role:** Systém rozlišuje role:
  * *Neregistrovaný návštěvník:* Pouze prohlížení mapy a kalendáře.
  * *Registrovaný uživatel:* Přidávání míst a recenzí.
  * *Administrátor:* Schvalování a mazání obsahu.

### Místa pro pozorování & Mapa
* **Interaktivní mapa:** Zobrazení mapy ČR OpenStreetMap s vyznačenými tmavými místy a vrstvou světelného znečištění.
* **Přidávní míst:** Uživatel může přidat nové místo (zadání názvu, kliknutí do mapy pro GPS, výběr stupně Bortleovy stupnice 1–9, popis přístupnosti).
* **Filtrování:** Vyhledávání a filtrace míst podle míry světelného smogu (Bortle), dojezdnosti autem a krajů ČR.
* **Oblíbené:** Uživatel si může ukládat lokality do seznamu "Oblíbené“.

### Komunita a záznamy
* **Záznam z pozorování:** Uživatel může k lokalitě přidat report z návštěvy, hodnocení a nahrát fotografii.

### Astronomická data & Externí integrace
* **Kalendář úkazů:** Přehled nadcházejících astronomických událostí seřazený od nejbližších.
* **Předpověď oblačnosti:** Aplikace stahuje z Open-Meteo API aktuální noční oblačnost (%) pro vybranou lokalitu.
* **Fáze Měsíce:** Systém zobrazuje aktuální fázi Měsíce.

---

## Nefunkční požadavky

* **Cachování API:** Dotazy na externí Open-Meteo API a další jsou cachovány, aby se předešlo překročení limitů a zpomalení webu.
* **Omezení souborů:** ahrávané fotografie jsou limitovány velikostí (max 5 MB) a povolenými formáty (JPEG, PNG, WebP).