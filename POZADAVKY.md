# Hotelový rezervační systém – požadavky

Webová aplikace pro rezervaci pokojů v hotelu. Backend: **Firebase** (Authentication, Firestore, Hosting).

## Funkční požadavky

1. Uživatel se může zaregistrovat pomocí e-mailu a hesla.
2. Po registraci systém odešle ověřovací e-mail. Rezervovat lze až po potvrzení e-mailu.
3. Uživatel se může přihlásit a odhlásit.
4. Uživatel vidí seznam pokojů (typ, cena, kapacita).
5. Uživatel si může zarezervovat pokoj na zvolený termín (od–do).
6. Systém nedovolí rezervovat pokoj, který je v daném termínu obsazený.
7. Rezervace se uloží do databáze (Firestore).
8. Uživatel vidí své rezervace a může je zrušit.
9. Admin se po přihlášení dostane do administrace a vidí všechny rezervace a uživatele.
10. Admin může rezervace upravit nebo smazat.

## Nefunkční požadavky

- **Bezpečnost:** autentizaci zajišťuje Firebase Authentication. Firestore Security Rules zajistí, že uživatel vidí jen své rezervace a všechna data vidí pouze admin. Role admina je uložená v databázi (`role: "admin"`), ne natvrdo v kódu.
- **Výkon:** stránka se načte do 3 sekund.
- **Použitelnost:** responzivní design (mobil i PC), jednoduché a přehledné ovládání.
- **Dostupnost:** aplikace běží na Firebase Hostingu a je dostupná 24/7.
- **Kompatibilita:** funguje v prohlížečích Chrome, Firefox a Edge.
- **Spolehlivost:** data jsou uložena v cloudu a nezávisí na zařízení uživatele.
