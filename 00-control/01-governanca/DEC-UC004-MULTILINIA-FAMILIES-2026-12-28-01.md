# DEC-UC004-MULTILINIA-FAMILIES-2026-12-28-01 · Preus originals i arrels comercials V7

- Data: 28/12/2026.
- Aprovació d'abast: Meriem demana finalitzar el descompte GRUP, famílies heterogènies, arrels fiscals i cobertura històrica, integrar a main i conservar el mode transitori sense activar flags.
- Estat: IMPLEMENTAT PARCIAL — codi candidat; proves pures locals. No és acceptació fiscal ni GO de DEV.
- Decisions base: [alta inicial](DEC-UC004-MULTILINIA-ALTA-INICIAL-2026-12-28-01.md). Se'n substitueix només la barrera absoluta per a famílies PACK/GRUP/CURS disjuntes i descompte GRUP amb tarifa UC091 acreditada. La resta de garanties es mantenen.

## Criteris

1. Una F1 V7 del mateix curs/edició pot seleccionar productes de diferents IDPAG i operacions comercials disjuntes. Es conserva la selecció signada i la línia fiscal agrupada; cada producte es materialitza només amb el seu propietari PACK/GRUP. Les línies lliures no tenen propietari matrícula. Cobertura i CHARGE es computen per membre, no pel total físic de la línia.
2. L'alta llegeix tota la família i adquireix el lease i FLOW de la unió de membres. Revalida abans d'UC069; el vincle es fa dins ALTA i l'ACK WEB és recuperable després del commit. Les arrels diferents, pertanyents a una mateixa compra, només es reutilitzen amb materialització i lots acreditats; no es torna a emetre una matrícula ja coberta.
3. Per GRUP, el preu original és la revisió acceptada UC091, no A_PAGAR reduït. Es preserven brut, descompte original i net comercial. El descompte addicional és fiscal V7; l'import efectiu per membre prové del journal i del propietari de cobrament. El terminal GRUP compartit transitori contrasta el pendent i pagat efectius abans de reservar la comanda, sense canviar la tarifa congelada.
4. Si hi ha cobraments històrics sobre el mateix IDPAG, cada rebut s'ha de poder verificar contra la família i la cobertura existent. Un producte sense materialització només pot continuar amb cap original, zero pagat i sense relacions fiscals, claims ni fons. Cap import inferit, simulació operativa o F1 duplicada.
5. Conservar les restriccions de receptor fiscal existent, quota pròpia USOC, grup sense quote UC091 vàlida, rebuts sense titularitat i particions sobreposades de famílies diferents. El contracte bancari UC091 opcional encara no suporta un deute corregit. No s'activen flags ni es proposa eliminar aquestes barreres sense implementar-ne el propietari coordinat.

## Evidència i límits

- PHP WASM 8.5: 19 comprovacions d'alta V7 pures (inclouen descompte, arrel anterior acreditada, selecció ja coberta i membre aliè); 42 proves enriquidor UC091, 39 contracte quote i 23 quote-to-builder, zero fallades.
- Lint PHP dels fitxers modificats. QA MySQL8 WEB/SIF, HTTP, Redsys, AEAT, PDF i hosting DEV: NV. Les proves pures no acrediten dades històriques reals ni concurrència física.
- No hi ha DDL, secrets, flags, migracions, emissors AEAT ni desplegament. Criteri NO GO operatiu fins a acceptació real. PENDENT VALIDACIÓ FISCAL si l'assessor ha de validar el moment d'emissió i la composició de la F1.
