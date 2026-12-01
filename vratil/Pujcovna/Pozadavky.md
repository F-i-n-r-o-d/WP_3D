# Požadavky na rezervační systém půjčovny lyží

## Popis projektu

Cílem projektu je vytvořit webovou aplikaci pro půjčovnu lyží ve frameworku Laravel. Aplikace umožní správci udržovat nabídku lyží a přihlášeným uživatelům rezervovat si vybraný pár na určitý termín. Uživatel má přehled o svých rezervacích a může je zrušit. Systém při vytváření rezervace ověřuje dostupnost lyží, aby stejný pár nebyl rezervován více uživateli na překrývající se termíny.

## Uživatelské role

- **Přihlášený uživatel** si prohlíží nabídku lyží, vytváří rezervace a může zobrazit nebo zrušit své vlastní rezervace.
- **Správce** udržuje nabídku lyží. Může přidávat nové páry, upravovat jejich údaje a vyřazovat je z nabídky.

## Funkční požadavky

1. **F01 – Přihlášení a odhlášení.** Systém umožní uživateli přihlásit se a odhlásit se. Vytvoření rezervace, přehled vlastních rezervací a jejich zrušení jsou dostupné po přihlášení.

2. **F02 – Zobrazení nabídky lyží.** Systém zobrazí seznam lyží zařazených do nabídky. U každého páru uvede základní údaje, například název, typ a délku. Uživatel si z nabídky vybere pár, který si chce rezervovat.

3. **F03 – Správa nabídky lyží.** Správce může přidat nový pár lyží, upravit jeho údaje nebo ho vyřadit z nabídky. Vyřazený pár už nebude možné vybrat pro novou rezervaci. Údaje o dříve vytvořených rezervacích zůstanou dostupné.

4. **F04 – Kontrola termínu a dostupnosti.** Uživatel zadá datum začátku a konce rezervace. Systém zkontroluje, zda jsou obě data vyplněná a datum konce není dříve než datum začátku. Poté ověří, zda se zadaný termín nepřekrývá s nezrušenou rezervací stejného páru lyží.

5. **F05 – Vytvoření rezervace.** Pokud je termín platný a vybraný pár je dostupný, systém uloží rezervaci k účtu přihlášeného uživatele a zobrazí potvrzení. Pokud je pár v daném termínu obsazený, systém rezervaci odmítne a uživatele na to upozorní.

6. **F06 – Přehled vlastních rezervací.** Uživatel si může zobrazit seznam svých rezervací. U každé rezervace jsou uvedeny vybrané lyže, datum začátku, datum konce a stav rezervace.

7. **F07 – Zrušení rezervace.** Uživatel může zrušit vlastní rezervaci. Systém změní její stav na zrušenou a při dalším ověřování dostupnosti už tuto rezervaci nezapočítá.

## Nefunkční požadavky

1. **N01 – Bezpečnost a ochrana údajů.** Hesla budou uložena v podobě hashe pomocí nástrojů Laravelu. Aplikace bude ověřovat oprávnění na serveru. Správu nabídky může provádět pouze správce a uživatel má přístup pouze k vlastním rezervacím.

2. **N02 – Spolehlivost rezervací.** Kontrola dostupnosti a uložení rezervace musí fungovat i při současném odeslání více požadavků. Pokud se dva uživatelé pokusí rezervovat stejný pár na překrývající se termíny, systém smí potvrdit nejvýše jednu z těchto rezervací.

3. **N03 – Srozumitelné ovládání.** Formuláře budou mít jasné popisky. Chybová hlášení uvedou konkrétní důvod, proč akce neproběhla, například chybějící datum nebo obsazený termín. Po úspěšném vytvoření či zrušení rezervace se zobrazí potvrzení.

4. **N04 – Přizpůsobení velikosti obrazovky.** Nabídka lyží, rezervační formulář a přehled rezervací budou použitelné na počítači i mobilním telefonu. Hlavní ovládací prvky budou dostupné bez vodorovného posouvání stránky.

5. **N05 – Udržovatelnost.** Kód bude dodržovat běžnou strukturu projektu v Laravelu. Zobrazení stránek, zpracování požadavků a práce s databází budou oddělené, aby se daly jednotlivé části aplikace samostatně upravovat.