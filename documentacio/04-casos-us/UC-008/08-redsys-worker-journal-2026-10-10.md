# UC-008 — Journal inicial en el worker de callbacks Redsys

**Data de treball:** 10/10/2026. **PR pare requerida:** #358, `fix/uc-008-atomic-open-journal-2026-10-09`. **Coordinació:** UC-003/006/014/063 (Redsys); no traslladar en bloc la #236.

## Situació ACTUAL a main

`sif/src/Service/RedsysCallbackWorker.php::moveToIncident()` fa `markIncident()` i `IncidentRepository::openDetailed()` sota la mateixa transacció. En canviar el callback a `INCIDENT`, persisteix una incidència a `errors_verifactu` però no l'acció inicial `OPEN` de `sif_incident_action`. No canviar signatura, retries, codes, HMAC, payloads Redsys o l'estat del callback.

## Correcció desenvolupada (stacked sobre #358)

Canvi puntual de `openDetailed()` a `openDetailedWithJournal()` amb actor `redsys-callback-worker` i rol `SYSTEM`. El mètode pare de #358 detecta que `PDO::inTransaction() === true` i no crea ni confirma una transacció aliena. Així, `markIncident`, alta i `OPEN` continuen sota el `beginTransaction/commit/rollback` original del worker.

### Proves de regressió en `RedsysCallbackWorkerTest.php`

- Conflicte funcional: job `INCIDENT`, una incidència i **una acció OPEN**, amb `ACTOR_ID=redsys-callback-worker` i `ACTOR_ROLE=SYSTEM`.
- Factura inexistent durant l'alta: rollback del canvi del job, **zero incidències i zero accions**.
- Reprocessament del mateix job: mateix identificador, **una sola acció OPEN**, sense duplicar l'historial.
- Les proves ja existents de reintent tècnic, dades sensibles, concurrència i processament complet es conserven.

## Límits i validació

El canvi depèn de la **PR #358**, encara DRAFT; no es pot fusionar sobre main directament. L'aparició de `OPEN` no fa automàticament backfill d'incidències antigues. Les proves MySQL són preparades, **no declarades executades**. Cal executar `php -l` dels dos fitxers modificats i la suite SIF en **MySQL 8 test exclusiu**, amb `SIF_ENV=test`. No connectar a PRE/PROD per executar `TestDatabase::fresh()`.

**NO-GO merge/deploy:** fins integrar #358, verificar regressions Redsys en BD test, i assegurar que el callback signat manté la mateixa idempotència i el mateix estatus. No modifica altres components compartits ni `original/`/còpies de Drive.
