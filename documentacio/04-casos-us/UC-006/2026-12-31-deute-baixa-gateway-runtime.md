# UC-006 — Checkout deute de baixa: frontera Redsys (31/12/2026)

Acord de Meriem: corregir la pàgina identificada a l'auditoria de producció. Continuïtat de [DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01](../../../00-control/01-governanca/DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md). La prioritat d'AEAT, QR i Google Calendar queda ajornada, sense modificar cap flag ni funcionalitat.

## Causa i correcció

El confirmador WEB i el mirall PAY permetien una URL HTTPS d'un dels dos hosts Redsys si coincidia amb l'host declarat, sense verificar entorn, port o ruta exactes. La comprovació de gateway/callback/credencials era posterior al `start()` que pot crear un DS_ORDER. El client SIF continua restringit a DEV/TEST i conserva la porta de negoci, verificació de token, confirmació de dades i autoritat del ledger; aquesta correcció no l'obre a PRE/PROD.

- `CourseRedsysGatewayGuard::fromEnvironment()` exigeix coherència de URL i host amb l'entorn i bloqueja conflictes amb `SIF_REDSYS_PAYMENT_URL`; no s'usa l'excepció LIVE de CURS. Es manté l'obligatorietat de configurar explícitament URL i host.
- `PrismaPayUrls` fixa host PAY, callback signat i retorns a l'entorn canònic `development`/`test`, no a un host arbitrari escollit pel runtime. L'àlies antic `dev` no és una identitat canònica de les utilitats compartides; no es reintrodueix.
- Abans de `start()`: gate existent, passarel·la, origen PAY, callback, credencials locals i terminal configurat. Després de `start()`: terminal retornat, ordre, import i autorització SIF es continuen comprovant. No es canvien imports, DS_ORDER, credencials, drets, assentaments, signatura, HTML ni rutes.
- Fitxer original `web/public/pagina_deute_baixa_confirmar.php` i mirall `sif/private/checkout-release/pagina_deute_baixa_confirmar.php` idèntics. SHA al manifest privat actualitzat. Els dos guards ja formen part de la release; no hi ha nova dependència externa.

## Proves i desplegament

`web/tests/withdrawn_debt_gateway_guard_no_db.php`: 44 comprovacions PHP 8.3 WASM de la pàgina real amb observador del client que avorta abans de qualsevol operació SIF o Redsys (zero xarxa, signatura, BD o cobrament), paritat WEB/PAY i manifest. `web/tests/course_redsys_gateway_guard_test.php`: 23 casos PASS. Lint PHP. La suite general `web/tests/pay_browser_privacy_contract_test.cjs` falla per recompte fix de 29 rutes (actualment 30); ni les rutes ni aquesta suite s'han modificat. No atribuir el desajust preexistent a aquesta correcció ni declarar PASS global.

Transferència selectiva: WEB `htdocs/public/pagina_deute_baixa_confirmar.php`; PAY al directori privat configurat per `SIF_PAY_WEB_ROOT`, `pagina_deute_baixa_confirmar.php` i `release-manifest.json`. Conservar `inc/CourseRedsysGatewayGuard.php` i `inc/PrismaPayUrls.php` al mateix arbre. No publicar la còpia privada. No hi ha canvis INTRANET (inventari funcional sense impacte), pin, flag, runtime, AEAT, QR, Google, migració o pagament. Desplegament i acceptació real pendents; cap GO PRE/PROD.
