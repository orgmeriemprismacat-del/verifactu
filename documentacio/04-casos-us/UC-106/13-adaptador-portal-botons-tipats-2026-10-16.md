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

## Continuació executable i regressió aïllada

**HEAD inspeccionat:** `9e2da7e04fee89389377b4253939de27f47e9aac`, blob del client `fa4e5a7cc6b34fc72db99083c891e6910af52924`.

- Quan el botó `pay-IDPAG-I/R` aporta també `data-idpag`, s'exigeix que els dos valors siguin idèntics; els identificadors discordants no arriben a l'AJAX.
- `coursePaymentOrigin()` comprova l'origen HTML amb el mateix allowlist HTTPS que l'origen consultat per AJAX. No accepta una URL arbitrària ni la producció com a substituta de DEV.
- El fragment `#v1` retornat pel servidor ha de contenir literalment l'`IDPAG` seleccionada pel botó abans de navegar. No és una substitució de la signatura HMAC, de l'autenticació Moodle ni de la relectura obligatòria a PAY.
- El test `intranet-alumne/tests/course_payment_browser_test.cjs` inclou aquests refusos i conserva G/P/T i el botó autònom.

**PASS executat:** 47 assertions en un motor JavaScript V8 sobre el blob real publicat, amb classes `URL`, DOM i `fetch` simulades. Cobertura: CURS/G/P/T, IDs incomplets, conflictes `data-idpag`, origen PAGE/PAY, diferència entre IDPAG sol·licitada i retornada i botó de pantalla nova. **Límit:** no és Node CLI complet, navegador real, HTTP, CORS ni MySQL; les proves finals continuen NO EXECUTADES. Fitxer de resultats: [evidència del client](../../05-proves-i-evidencies/UC-106/2026-10-16-portal-client-defenses-no-env.json).

**Pendent:** #1004 (consum real del token a PAY), #1012 (tipus d'USUARI i titularitat), #996 (reclassificació AP) i overlays de layout. La preparació del codebase no autoritza merge ni desplegament.
