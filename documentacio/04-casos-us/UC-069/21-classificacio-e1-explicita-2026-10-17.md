# UC-069 · Exempció E1 explícita a totals i línies del builder UC-004

**17/10/2026 — CORREGIT EN LA CANDIDATA PROPIETÀRIA #1067 · NO-GO D'ACTIVACIÓ.** Sense merge, desplegament, DDL, FTP, dades reals o activació. Main de tall `489c2bcff4a1dae1b95c369c171e817f199a1142`, font del builder abans del canvi: blob `fcf7e1bc0e7d574f3b9c5cd7dc9945eb3b36a2b3`.

## Contracte i font fiscal prèvia

La política del projecte i l'històric de la #501 prohibeixen inferir automàticament la causa d'exempció a partir d'un `EXEMPT` genèric. La **font exacta de la correcció aprovada** es conserva a `documentacio-pendent-validacio/UC-FISCAL-E1/font501/sif/src/Service/InvoiceBeforePaymentPayloadBuilder.php.txt` (blob `bb8c6117d01f37d5caacdefe04da10c496d40527`). Aquesta correcció estava **documentada però no integrada funcionalment** perquè la PR #824 havia preservat els deltes de #501 sense substituir el runtime de main. No es declara que l'històric #501 sigui una autorització automàtica de tots els cursos.

## Defecte reproduït i codi implementat

`InvoiceBeforePaymentPayloadBuilder::applyUc004ExemptionToBlock()` assignava `exemption_reason='E1'` quan `iva_regim='EXEMPT'` tenia una causa absent, nul·la o buida, tant en totals com en línies. Això podia congelar un règim fiscal que el caller **no havia proporcionat explícitament**.

**Correcció propietària #1067:** si el règim és `EXEMPT`, el builder exigeix `exemption_reason` **string no buida i E1** (normalització `trim` + majúscules); rebutja absents, tipus no textuals i causes incompatibles amb **422**. No canvia l'ID de la inscripció, la clau idempotent, els imports ni el règim dels blocs no-EXEMPT. No admet pagaments inicials. La capa de preparació `InvoiceBeforePaymentServerPayloadAssembler` ja proporciona explícitament `E1` en els snapshots sintètics de cursos que construeix; no s'ha canviat aquest assembler ni inventat un criteri d'elegibilitat nou.

**Blobs:** builder main antic `fcf7e1bc0e7d574f3b9c5cd7dc9945eb3b36a2b3`; nou `5d64e8c97ecc2e74309447557b436ad0ae4496a2` (commit `039420c8ade1a272b3ec12e4074b851a2dbfd887`). Runner exacte `sif/tests/run-uc069-explicit-e1-no-db.php`, blob `48274f2c6abc642118076d6a37277b8b5a094a92`. Workflow UC069 V2 atomic afegeix `php -n` del runner i lint del builder/test a PHP 8.2/8.4.

## Proves executades localment i comparació A/B

PHP **8.4.24 -n**, classe productiva del builder i `SifException` copiades **byte-idèntiques** als blobs GitHub (verificació `git hash-object`). El runner local és igual byte a byte al versionat i és **autònom/no-DB**.

| Resultat | Antic | Corregit |
| --- | --- | --- |
| 20 comprovacions de totals, línies, imports i payment | **12 PASS / 8 FAIL**, exit 1 | **20 PASS / 0 FAIL**, exit 0 |
| Fallback incorrecte davant exempció absent/nul·la/buida | 8 acceptacions indegudes | 8 denegacions 422 |
| Dades E1 ja explícites / idempotència | PASS | PASS |
| Lint del builder i runner | PASS | PASS |

**Límits:** no s'ha executat el workflow complet sobre checkout integral de GitHub ni la suite SQL, cap consulta real sobre l'elegibilitat E1 del curs, HMAC/HTTP, Redsys, PDF/QR/AEAT o SMTP. La selecció fiscal del curs i el hardcode E1 de l'assembler **continuen requerint validació del negoci/fiscal abans de l'activació**; aquest canvi només impedeix que el builder afegeixi una causa absent. És un guard de classificació explícita, no una aprovació tributària nova.

## Dependències i estat

#1067 conserva el receptor UC004-V2 i la persistència de confirmació. #1070 és propietària independent del guard de `InvoiceService` del caller directe. #1071 té regressions apilades de signatura/sessió. #1069 és candidata de cutover UI bloquejada; la #1067 conserva el **503 incondicional**. Les PR #871/#1063/#1065 ja són a main. #942/#945/856 mantenen l'abast d'identitat/fiscalitat internacional i multireceptor, amb `IDOtro` OFF i executor N factures/1 CHARGE incomplet.

**Estat UC-069 global: implementació parcial en candidates; NO-GO d'integració/deployment/fiscalitat i proves d'entorn.**
