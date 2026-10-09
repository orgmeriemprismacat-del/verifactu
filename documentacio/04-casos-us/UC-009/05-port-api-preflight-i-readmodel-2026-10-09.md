# UC-009 — API de preflight fail-closed i projecció d'intents

**Data:** 09/10/2026. **Base:** PR #313 (`fix/uc-009-ledger-worker-gates-2026-10-09`). **Branca:** `fix/uc-009-api-preflight-ledger-read-2026-10-09`. Recuperació selectiva de la PR #213; `main` no queda alterat.

## Components

- `sif/public/api/aeat/operations.php`: `action=preflight` executa `AeatPreflight`, `MigrationRunner::inspect()` i auditoria `InvoiceTypeCoverageAuditService` sobre la BD; `ready` és true **només** quan preflight, schema i política F3 són vàlids. Exposa `schema_ready`, `declared_invoice_scope_valid`, `required_checks` sense detallar SQL ni paths privats; errors interns inesperats redactats.
- `sif/src/Service/AeatPreflight.php`: retorna `required_checks` diferenciant bloquejants de diagnòstics.
- `sif/src/Repository/AeatOperationsReadRepository.php`: inclou `RELEASE_ID` juntament amb `ENVIRONMENT` a la projecció dels intents; no exposa cap fitxer gate.
- `sif/tests/Integration/AeatOperationsReadRepositoryTest.php`: comprova TEST/PROD i release a la projecció; prohibeix exposar `RELEASE_GATE_FILE`.
- `sif/tests/Unit/AeatPreflightTest.php`: comprova distinció de `required_checks`.
- `sif/tests/Integration/AeatOperationsPreflightContractTest.php`: nou test de contracte font fail-closed i redacció d'errors, inscrit al runner `sif/tests/run-uc009-tests.php`.

## Dependències

Depèn de la columna `RELEASE_ID` afegida a #313; no fusionar a main abans de #313. No depèn de la PR #316 (reconciliació), que pot revisar-se en paral·lel després de #313. La PR #302 modifica **només el preflight CLI**, i no s'ha tocat aquell fitxer en aquest paquet.

La UI de `codi-drive/intranet-actual/` encara mostra checks diagnòstics amb semàntica anterior i no presenta `RELEASE_ID` en el detall. **No es declara completada la pantalla.** Cal fer port selectiu cap a `intranet/`, contrastant dependències de sessió, menú, inclosos CSS/JS, i tests E2E, sense copiar indiscriminadament codi de procedència.

## Criteris de prova

1. Executar proves amb MySQL `sif_test*` i migracions de #313 aplicades; comprovar que `ready=false` si schema o F3 no són vàlids, independentment de la readiness del certificat.
2. Confirmar que les accions `summary`, `list`, `detail` exigeixen READ i que reconcile continua requerint rol específic, HMAC i CSRF del bridge.
3. Confirmar que no s'exposen SQL, passwords, XML, path del gate o missatges interns a la resposta del navegador.
4. Executar `php sif/tests/run-uc009-tests.php`, CI amb passos reals i la prova PRE de rols/consulta; capturar logs i HEAD SHA.

**Estat:** codi i tests a branca; comparació estàtica feta; execució PHP/MySQL, preproducció i desplegament **NO VERIFICATS**. PRODUCCIÓ **NO-GO**.
