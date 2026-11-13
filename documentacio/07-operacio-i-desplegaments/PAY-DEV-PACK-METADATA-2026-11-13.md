# PAY-DEV · PACK/GRUP: eliminar el lector CMS de les pàgines transaccionals

**Data:** 2026-11-13. **Estat:** correcció proposada de codi i prova estàtica; validació al hosting pendent.

## Incidència
A `GET /packs/confirmacio/v2.…` el navegador mostra «El servei de pagament no està disponible temporalment». El missatge literal pertany a `sif/public/pay-web.php` i es pot produir per:
- HTTP 503 si falta `SIF_PAY_WEB_ROOT` o algun fitxer privat de checkout;
- HTTP 500 si un `require` del PHP privat llença una excepció.

Sense l'estat HTTP i la línia de log del mateix intent no s'ha verificat quina d'aquestes branques ha ocorregut. **No afirmar que aquesta correcció resolgui un 503 de configuració.**

## Defecte de codi observat
`pagina_confirmacio_grup_automatic.php` i `pagina_pagament_grup_automatic.php`, tant a `web/public/` com al mirall privat `sif/private/checkout-release/`, carreguen `inc/buscarMetaTags.php`. Aquest lector fa una consulta a `amigable` per la URL *completa* i construeix després una SQL `SELECT ... WHERE ID_URL = ` fins i tot quan no existeix una fila. Les rutes amb bearer dinàmic `/packs/confirmacio/v2.…` i `/pagaments/HASH` no poden dependre d'un registre del CMS. Amb MySQLi estricte, una SQL incompleta pot causar `mysqli_sql_exception` i la resposta 500 genèrica del gateway.

## Canvi acotat
- Retirar el `include inc/buscarMetaTags.php` de les dues pàgines transaccionals.
- Afegir un `<title>` estàtic i mantenir `noindex,nofollow,noarchive`.
- Fer idèntiques les fonts WEB i el mirall privat PAY.
- **No canviar** token/cookie, `IDPAG`, dades fiscals, CSRF, rutes, SIF, Redsys, import, factures, SMTP ni cap flag.

Prova: `node sif/tests/run-uc015-pack-transaction-metadata-static.cjs` (només codi/font; no acredita PHP nadiu, MySQL ni HTTP).
El `sif/scripts/build-pay-dev-overlay.cjs` empaqueta PAY des de les fonts `web/`; el mirall versionat és de coherència, no és un substitut del builder. Cal regenerar el paquet abans de publicar.

## Diagnòstic i verificació després del desplegament controlat
1. Al log privat PHP de PAY-DEV, correlacionar l'hora de la petició (sense copiar el token) i distingir `PAY_WEB_PRIVATE_CHECKOUT_ROOT_NOT_READY`, `PAY_WEB_PRIVATE_CHECKOUT_FILE_NOT_READY file=pagina_confirmacio_grup_automatic.php` o `PAY checkout failure: mysqli_sql_exception … file=pagina_confirmacio_grup_automatic.php`.
2. Si és root/file 503, comprovar en FileZilla `SIF_PAY_WEB_ROOT` al `runtime-secrets.ini` privat i existència dels fitxers del paquet a `htdocs/private/checkout-release/`. No copiar secrets, ni activar cobrament per saltar el guard.
3. Si és SQL/PHP 500, publicar únicament el delta del checkout amb backup i comprovar un GET del mateix enllaç ja emès; no repetir l'alta WEB ni generar un nou `IDPAG`.
4. Si la pàgina carrega però falla el resum/continuació PACK, revisar també la PR [#1637](https://github.com/orgmeriemprismacat-del/verifactu/pull/1637) (encara DRAFT en el moment d'aquesta correcció): identificació d'`inscripcions.ID` vs `IDPAG`, JS i lector AJAX. Integrar coordinadament abans de declarar el circuit complet.
5. Només després, validar HTTP/JS, BD WEB, preparació de la intenció SIF, Redsys TEST, callback, `CHARGE`, factura i retorn amb prova real; documentar els resultats i separar-los de la verificació de fonts.

**Prohibicions:** cap nou pagament per provar un error de GET sense comprovar l'estat de l'intent anterior; cap canvi directe a taules econòmiques; no publicar tokens, noms fiscals, contrasenyes ni captures de secrets en logs o PR.

## Traçabilitat
Relacionada amb el runbook `PAY-DEV-PRIVATE-CHECKOUT-503-2026-11-04.md` i les correccions de metadades transaccionals CURS de les PR #1655/#1657. És una reparació de dependència accidental del CMS; no introdueix una decisió comercial/fiscal ni n'atribueix aprovació.
