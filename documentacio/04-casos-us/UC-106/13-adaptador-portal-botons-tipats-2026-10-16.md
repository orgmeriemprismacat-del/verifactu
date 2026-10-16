# UC-106/13 — Captura estricta dels botons CURS del portal (16/10/2026)

**Base:** `main@23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`. **PR propietària:** #1031 (draft). La regla de matrícula persistent i les tres vies d'accés continuen sense canvis. UC-115 pausada.

## Defecte, recuperació i correcció

El listener de captura de `intranet-alumne/js/course-payment.js` interceptava qualsevol `.payInsc` amb ID incomplet o sense tipus, impedia el handler llegat i intentava el flux CURS. També calia assegurar que un atribut `data-idpag` afegit per un altre component no permetés capturar un botó explícit G/P/T.

Ara, si el botó té `id`, l'adaptador només el captura amb forma exacta de tres peces `pay-<IDPAG>-I` / `pay-<IDPAG>-R`. Si no té `id`, requereix que el botó de la pantalla autònoma declari `data-idpag`. Els botons de tipus G/P/T o de producte desconegut no es modifiquen encara que tinguin `data-idpag`; es conserven els seus consumidors i l'autorització del servidor. La validació posterior de l'IDPAG, titularitat, deute i token continua al servidor. No es toca cap URL PAY, SIF, escriptor, factura, correu o regla fiscal.

## Proves i estat

Regressions afegides al runner existent `intranet-alumne/tests/course_payment_browser_test.cjs`:
- cinc IDs no tipats/estranys sense fetch ni `stopImmediatePropagation`;
- G/P/T amb `data-idpag` que continuen passant al handler original;
- botó nou sense ID però amb `data-idpag`, que conserva la via CURS.

**Revisió estàtica:** només JS d'adaptació i runner, contracte explícit d'ID; cap altra família modificada. **Runner Node CLI: NO EXECUTAT** en aquesta revisió; les proves escrites no acrediten PASS. **NO EXECUTAT/ajornat:** navegador i sessió Moodle, PHP/MySQL, HTTP, SMTP, Redsys/SIF, AEAT, E2E i UC-107-FIN. No s'ha fet merge, FTP, DDL, migració, configuració ni activació de flags.

## Dependències sense competència

- #1012: lectura i contracte `inscripcions.USUARI` contra l'identificador Moodle, més consulta de metadades read-only. No es modifica.
- #1004: selector PAY per `CourseCheckoutToken`; manca al blob canònic. No es duplica ni es restaura `LegacyPaymentToken`.
- #996: guard AP/USOC sobre denegació amb oferta immutable; no es modifica.
- Els layouts històrics originals `intranet-alumne/meus-cursos.php` i `intranet/alumnes-mostrar-alumne.php` només tenen overlays preparats; la promoció requereix revisió de les dependències del canal.
- Les fitxes/UML originals amb reserva de plaça queden com a històric, **SUPERADES PER DEC-UC106** per a la regla de caducitat, sense reclassificació en bloc.

**UC-106 continua PARCIAL / NO-GO**: aquest increment elimina un bug de navegació del client, no acredita la funcionalitat E2E de les tres vies ni l'entorn final.
