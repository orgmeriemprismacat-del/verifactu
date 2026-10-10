# UC-008 — Journal inicial en el worker de documents fiscals

**Data de treball:** 10/10/2026. **PR pare requerida:** #358, `fix/uc-008-atomic-open-journal-2026-10-09`. **Coordinació:** UC-004 (generació, custòdia i reintents del document fiscal); no barrejar amb enviaments a AEAT ni amb correccions Redsys.

## Situació ACTUAL a main

`FiscalDocumentJobProcessor::openTerminalIncident()` crea `errors_verifactu` amb `openDetailed()` quan un treball de documentació fiscal arriba a `ERROR` (o quan es detecten `ERROR` terminals sense incident en recuperar la cua). Aquesta crida **no** genera un `OPEN` inicial a `sif_incident_action`. El caller ja utilitza `TransactionRunner` i no s'ha de fer cap commit intern addicional.

## Correcció desenvolupada (stacked sobre #358)

Substitució només de `openDetailed()` per `openDetailedWithJournal()`, amb `actor_id=fiscal-document-worker` i `actor_role=SYSTEM`. A causa de la transacció existent, la nova API reutilitza el mateix context i registra `OPEN` només en una nova alta. Es conserven payload d'incidència, clau idempotent `DOCUMENT_JOB_ERROR|UUID_JOB`, dades de factura, snapshots congelats, retries, custòdia i transaccions fiscals.

### Proves ampliades en `FiscalDocumentJobProcessorTest.php`

- Job PROCESSING caducat després de reintents màxims: es converteix a ERROR i obre **una acció OPEN** amb rol SYSTEM i actor del worker; segon `processNext()` no duplica historial.
- Error terminal del renderer: mateixa factura/job, **una única acció OPEN** amb `INCIDENT_ID` coherent i sense duplicats en reexecució.
- Es preserven les proves existents de PDF correcte, snapshots, leases i condicions d'error.

## Límits i validació

Aquest PR és **dependent de #358**; no executar `openDetailedWithJournal()` en main fins integrar el pare. No afegeix migrations, no altera camps fiscals ni replana documents ja emesos. Per a la suite: `SIF_ENV=test`, MySQL 8 **exclusiu de test**, sense PRE/PROD. `TestDatabase::fresh()` pot esborrar dades de l'entorn de test configurat. PHP/DB tests preparats però no executats ni acreditats.

**NO-GO merge/deploy:** fins la suite UC-004/UC-008 sobre MySQL test, comprovació de retry idempotent, i coordinació d'implementació del PR pare.
