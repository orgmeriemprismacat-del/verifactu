# UC-015 · Extracció dirigida de verificació PACK — 10/10/2026

**Origen del treball:** #216 / #157 (candidat antic), revalidat contra `main@3fb8261d0b6cbd71df51a7c7212ec294e5b36a1f` i la PR compartida [#340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340). **No es copia ni altera cap worker d'UC-003, cap checkout ni original.** Aquesta branca és una extracció acotada del *consumidor* UC-015.

## Troballa i correcció

En `main`, `sif/scripts/verify-redsys-pack-preproduction.php --execute` cridava el processador manual `process-redsys-pack.php`; això no acredita `callback → queue → worker → factura/payment/ledger/outbox → sync`. La PR #340 ja desenvolupa `RedsysCallbackWorker::runOneForDsOrder` i `process-redsys-callback-queue.php --ds-order=`, junt amb fencing de claim i verificació del resultat; **continua DRAFT i sense proves reals MySQL**. No s'han duplicat aquests components.

Implementat en aquesta branca:
1. `sif/src/Service/RedsysPackWorkerAcceptanceGate.php`: valida format Redsys `DS_ORDER`, comprova abans de qualsevol preflight/execució que la classe worker de runtime tingui `runOneForDsOrder` i que el CLI de cua exposi la ruta dirigida; verifica estricament resposta worker `ok/targeted/ds_order/claimed=1/processed=1/retried=0/incidents=0`.
2. `sif/scripts/verify-redsys-pack-preproduction.php`: rebutja `--execute --diagnostic-process` i `--sync-legacy` fora diagnòstic, exigeix entorn test/preproduction i `DS_ORDER` canònic abans dels preflights; **si #340 no és present al runtime, `--execute` falla amb `targeted_worker_available=false` sense invocar cap worker**. El checkout/worker que ignore `--ds-order` no pot consumir ordres alienes per aquest camí. Es mantenen preflight PACK, preflight queue i preview, i s'exigeix igualtat de `DS_ORDER` en el preview; `--execute` usa només el CLI de worker `--limit=1 --ds-order=...` i verificació persistent completa `verify-redsys-pack-evidence.php`; el processador manual queda en mode explícit `--diagnostic-process` (també potencialment mutador; NO E2E).
3. `sif/tests/Integration/RedsysPackPreproductionBoundaryTest.php`: expectatives modificades per no certificar el processador manual com a worker productiu i per comprovar les fronteres de fallada tancada, la ubicació dels guards i l'evidència persistent.
4. `sif/tests/Unit/RedsysPackWorkerAcceptanceGateTest.php`, `sif/tests/run-uc015-worker-gate-offline.php` i `sif/tests/run-uc015-tests.php`: 8 proves unitàries per dades / resultat dirigit i inclusió a la suite selectiva.

## Evidència executada localment

- **PHP CLI 8.4.24**, 10/10/2026.
- Reconstrucció temporal d'aquests **cinc blobs exactes de GitHub**, comprovats amb `git hash-object`:
  - `sif/src/Service/RedsysPackWorkerAcceptanceGate.php` → `fd6c136e5a927fd29eaf8b5cbfc9694706468c23`.
  - `sif/tests/Unit/RedsysPackWorkerAcceptanceGateTest.php` → `66527f39867bc10f8fcd4e3b75abb0e409b55e15`.
  - `sif/tests/run-uc015-worker-gate-offline.php` → `6a4fc9d1a40a30608bd0111192d3e880f9e0987b`.
  - `sif/src/autoload.php` de main → `90a706911186688d3f4e81cdcd3ef137dddadbd8`.
  - `sif/tests/Support/Assert.php` de main → `d0d2e652fd7129cc9009d9fd1091e0ef1230721f`.
- **Lint PHP** dels tres primers: **3/3 PASS**.
- **Execució real** `php sif/tests/run-uc015-worker-gate-offline.php`: **8 PASS, 0 FAIL, exit 0**, nom dels casos:
  1. testAcceptsCanonicalOrderAndRejectsUnsafeValues
  2. testFullySuccessfulTargetedWorkerIsAccepted
  3. testRejectsUnrelatedOrUntargetedWorker
  4. testRejectsZeroOrMultipleClaimsAndUnprocessed
  5. testRejectsRetriesAndIncidents
  6. testRejectsTruthyStringsAndMissingCounters
  7. testRejectsFailureStatusEvenWithSuccessCounters
  8. testMissingWorkerScriptIsFailClosed
- Empremta SHA-256 de la sortida stdout exacta del runner: `e5fa3b35330afa4cd4d10415974a90d8bcb22075f737cb303ffc3ecd628423c4`.

**Limitació rigorosa:** aquest runner executa la política real però **no invoca SQL ni el CLI productiu ni `verify-redsys-pack-preproduction.php` complet**. Lint del verificador complet i de la boundary modificada **PENDENTS**; els asserts de la boundary antiga s'han actualitzat estàticament però la seva execució no s'ha fet aquí. PHP `pdo_mysql` no disponible al runtime local; GitHub Actions continua sense verificació UC-015 acreditada. No interpretar els 8 PASS com E2E.

## Dependències i gates pendents

- #340 UC-003 (worker dirigit, fencing i `assertCompletedResult`) **ha d'estar integrat i verificat** abans que `--execute` funcioni; actualment aquest mode ha de **fallar tancat**.
- #293 UC-063 (unicitat DS_ORDER davant concurrència) continua DRAFT; cal proves reals d'idempotència SIF i callback simultani a MySQL 8.
- #271 (gp2 navegador PACK/GRUP) no forma part d'aquesta extracció, necessita política d'enllaços legacy/caducitat.
- E2E de PACK real: preflight + notif validada → worker selecciona exclusivament DS_ORDER → exactament 1 job → factura/payment/relacions/ledger/outbox/fiscal/legacy, callback duplicat, dos jobs amb DS_ORDER diferents, retry i recuperació lock > TTL.
- PHP lint complet del verificador i boundary, suite selectiva, MySQL test controlat, CI, preproducció i SMTP.
- Revisar els canvis recents d'`main` i la PR #340 just abans de merge; confirmar que el contracte final del worker manté `targeted`, `ds_order`, `claimed`, `processed`, `retried`, `incidents` tipus enters.
- **NO-GO merge ni desplegament** fins resoldre les dependències. `original/` i `codi-drive/` no modificats. `sif/` no s'ha mogut, només corregit un consumidor específic UC-015.

**Seguiment documental:** [PR #392](https://github.com/orgmeriemprismacat-del/verifactu/pull/392) és la represa/fitxa/UML en branca independent; revalidar el seu README i vincular aquest candidat sense editar fitxers en paral·lel.