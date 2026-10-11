# UC-008 — Projecció de lectura i inventari de crides d'alta

Data: **09/10/2026**. Reconciliat contra `main` i candidata històrica [PR #236](https://github.com/orgmeriemprismacat-del/verifactu/pull/236). Aquesta peça ha de romandre independent de la [PR #358](https://github.com/orgmeriemprismacat-del/verifactu/pull/358) d'alta atòmica.

## Fuita constatada en la capa de lectura

A `main`, `IncidentLifecycleService::list()` retorna directament la llista de `IncidentRepository::list()`, que usa registres de `errors_verifactu` amb camps de negoci i de control. `view()` exposa la fila sencera de `IncidentRepository::findById()` i les de `IncidentActionRepository::listForIncident()`. Per tant, les respostes autoritzades, incloent-hi el rol lector, poden contenir:

- `errors_verifactu.IDEMPOTENCY_KEY`
- `errors_verifactu.IDEMPOTENCY_PAYLOAD_HASH`
- `sif_incident_action.IDEMPOTENCY_KEY`
- `sif_incident_action.PAYLOAD_HASH`

No és una exposició anònima: el servei exigeix permisos de lectura. Tanmateix, aquests valors tècnics **no són necessaris per a la pantalla** i no s'han de retornar ni als lectors ni als gestors.

### Correcció acotada

Un únic fitxer de producció modificat: `sif/src/Service/IncidentLifecycleService.php`. Abans de retornar JSON, `list()` i `view()` passen els registres per `publicIncident()` / `publicAction()`, extrets selectivament de la candidata #236. Les projeccions eliminen únicament els quatre camps indicats i preserven `ID`, `ESTAT`, `SEVERITY`, l'actor i els camps d'auditoria útils.

No es canvien el SQL, la persistència, els rols, els càlculs de hash, la lògica d'idempotència, la creació de factures ni els endpoints. Els valors privats continuen existint a MySQL per detectar peticions repetides o amb payload diferent.

### Proves noves

- `sif/tests/Unit/IncidentReadProjectionUnitTest.php`: 3 proves PHP sense BD (elimina camps sensibles, conserva dades útils i dades d'entrada originals; funciona si els camps són absents). Executables amb `php sif/tests/run-uc008-read-projection-unit.php`.
- `sif/tests/Integration/IncidentReadProjectionTest.php`: comprovació amb MySQL 8 del resultat de `list/view` des dels rols `SIF_ADMIN` i `AUDITOR_FISCAL`, del filtratge i de la conservació efectiva de les claus i hashes a la base de dades.
- `.github/workflows/uc008-read-projection.yml`: lint PHP 8.4 i unit tests sense BD. Els tests MySQL segueixen a la suite del SIF, amb la seva configuració d'entorn segur.

**NO declarar proves executades sense logs.** Si Actions no proporciona passos executats, el seu `failure` no constitueix una regressió demostrada.

## Inventari dirigit de callers `openDetailed()` i `open()` a main

Comprovats el **09/10/2026** sobre el codi real de `sif/src/Service/` i els endpoints de la UC-008 (mostreig dirigit; **no és encara una cerca exhaustiva dels ~900 PHP del SIF**).

| Fitxer / línia a main del snapshot | Crida verificada | Conseqüència i responsable |
|---|---|---|
| `sif/src/Repository/IncidentRepository.php:20` | `$this->openDetailed($db, [...])` | Entrada llegat sense journal; candidata de canvi a **PR #358** |
| `sif/src/Service/IncidentLifecycleService.php:76` | `$this->incidents->openDetailed($db, [...])` | Ja té `TransactionRunner` + append OPEN; refactor a mètode compartit a **PR #358** |
| `sif/src/Service/RedsysCallbackWorker.php:76` | `$this->incidents->openDetailed($db, [...])` | En errors permanents, marca job INCIDENT i obre registre sense acció inicial. **Coordinar UC Redsys abans de tocar el worker** |
| `sif/src/Service/FiscalDocumentJobProcessor.php:203` | `$this->incidents->openDetailed($db, [...])` | Document terminal ERROR sense journal OPEN; **coordinar flux de documents/UC-004** |
| `sif/src/Service/RedsysCallbackService.php:82` | `$this->incidents->open($db, ...)` | Usa entrada llegat; quedarà coberta per #358, sempre que els tests validin l'excepció i el rollback |
| `sif/src/Service/AeatReviewReconciliationService.php:105` | `->resolveAeatQueueReview(...)` | Mutació AEAT separada; **no modificar** en aquesta PR |
| `sif/src/Service/AeatEvidenceReconciliationService.php:226` | `->resolveAeatQueueReview(...)` | Mutació AEAT separada; **no modificar** en aquesta PR |
| `sif/public/api/incidents/manage.php:83` | `$service->open(...)` | Endpoint signat que ja passa pel servei; #358 reutilitza la transacció |
| `sif/public/sif/incidencies/actions.php` | `list/view` via servei | Exposició de la projecció corregida aquí |

S'han consultat també `InvoiceService`, `PaymentService`, `RedsysJobProcessor`, `TpvReconciliationService`, `ManualInvoiceService`, `ClaimPaymentService`, `AeatEvidenceReconciliationService` i altres serveis relacionats, sense detectar altres crides amb els patrons buscats. L'absència en aquest mostreig **no demostra** que no hi hagi altres callers.

### Ordre abans de la integració definitiva

1. Validar i integrar #358 **sense** canviar AEAT/Redsys en bloc, amb proves MySQL i concurrència reals.
2. En PR específica i coordinada amb la UC Redsys, adaptar `RedsysCallbackWorker::moveToIncident()` a l'API atòmica, preservant la transacció amb `markIncident()`. Afegir test de no-journal-orfe i callbacks repetits.
3. En PR de documents coordinada amb UC-004, adaptar `FiscalDocumentJobProcessor::openTerminalIncident()` a l'API atòmica i provar reintents de job/factura.
4. Auditar de manera exhaustiva la resta de callers i tota la superfície executable abans de marcar la UC-008 com a FINAL.

### Bloquejos i política de lliurament

`original/`, `codi-drive/` i `documentacio-pendent-validacio/` no s'han tocat. `sif/` només conté la projecció del servei i proves, sense reenviar expedients ni reprocessar pagaments. Els tests d'integració utilitzen `TestDatabase::fresh()`, destructiu **només en BD de test dedicada**, `SIF_ENV=test`. **No executar sobre PROD o PRE**. Les PR #315, #347 i #358 encara requereixen revisió/validació; no fer un merge massiu de #236.
