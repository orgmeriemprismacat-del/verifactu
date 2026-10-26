# UC-009 — Preservar `fiscal_queue.ID` BIGINT en Intranet (26/10/2026)

**Àmbit:** read model AEAT SIF i JS del panell preparat, PR #1297 DRAFT. Cap canvis a API HMAC, worker, RECONCILE, evidència, pagaments, migracions o flags.

## Defecte

El camp `fiscal_queue.ID` és un **BIGINT MySQL signat**. La vista d'Intranet feia `Number(queueId)` en detall, selecció i enllaç directe. JavaScript no representa exactament tots els enters de 64 bits: `Number('9007199254740993')` es converteix en un altre valor. En conseqüència, un operador podia sol·licitar o reconciliar un identificador diferent del mostrat, encara que l'API valida estrictament el format rebut. No tenim evidència que aquest cas s'hagi produït al hosting.

## Correcció

- `AeatOperationsReadRepository::listQueue()` i `detail()` projecten `ID` explícitament com a **string**, abans de serialitzar a JSON. No exposen cap payload fiscal addicional.
- La UI només admet identificadors decimals ASCII positius dins el rang BIGINT signat. Els manté com a strings des de l'enllaç `queue_id` o la fila de cua fins als POST `detail`, `reconcile` i `reconcile_evidence`. Rebutja números JavaScript insegurs, desbordaments i notació científica.
- `intranet/tests/run-uc009-prepared-browser-contract-no-db.cjs` passa de **10 a 15 casos**: inclou decimal de més de 53 bits, màxim BIGINT signat, zeros inicials i enllaços rebutjats. `AeatIntranetUiContractTest` ajusta el contracte del deeplink; `AeatOperationsReadRepositoryTest` comprova la projecció string quan es pugui executar amb MySQL de test.
- El servidor segueix sent l'autoritat: `AeatQueueIdInput::parse()` continua fent el control 422 abans de la consulta/conciliació fiscal. No s'ha obert el panell.

## Evidència i límits

Les fonts JS i el test oficial modificats s'han executat **completament en V8 amb mòduls Node simulats**, 15/15 PASS; no és `node` CLI, navegador real ni checkout complet. La comprovació exacta amb Node natiu i el test MySQL/PDO continuen **NO EXECUTATS**, documentats a #1309. No executar `TestDatabase::fresh()` en BD real. Sense merge, FTP, SOAP, DDL, 503 cutover o activació PROD.
