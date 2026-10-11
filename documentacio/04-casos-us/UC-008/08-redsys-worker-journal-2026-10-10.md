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

## Evidència executable local sobre el blob exacte (10/10/2026)

- Fitxer: `sif/src/Service/RedsysCallbackWorker.php`
- Git blob de la PR i del fitxer local reconstruït: **`bca7c7b61b9ee23701cf243c5b37d8477e10873f`** (igualtat contrastada amb `git hash-object`).
- SHA-256 del contingut: `7fd6bc3495f6c1375f1de3fe55e4676ca0d483e962f9e13cc311bb21d7d1c998`.
- **PHP 8.4.24, `php -l`: PASS, sense errors de sintaxi.**
- La còpia local es va reconstruir a partir del contingut del blob de GitHub, no d'una plantilla aproximada.
- **No executats:** fitxer de test `RedsysCallbackWorkerTest.php`, MySQL 8, fencing UC-003, retries reals, E2E, suite global. L'entorn local disposa de PHP però no de l'extensió `pdo_mysql`. GitHub Actions ha completat jobs abans de qualsevol pas (`steps=[]`) i no proporciona el log de feina corresponent.

**Aquest PASS valida només la sintaxi del fitxer de runtime indicat; no autoritza merge o desplegament.**
