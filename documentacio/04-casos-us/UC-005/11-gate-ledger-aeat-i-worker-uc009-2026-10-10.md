# UC-005 · Gate d'enviament AEAT i ledger d'intents (revisió 10/10/2026)

**Situació de codi:** guard `RectificationSourceAeatSendGuard` i bloqueig d'R òrfenes fusionats a `main` (#357, #389); **worker AEAT encara només a DRAFT #381** i productor UC-074 només a DRAFT #366. La UC-005 continua **NO-GO** en producció.

## Troballa funcional: «zero intents» no és «ATTEMPTS = 0»

El worker compartit `FiscalQueueProcessor::processNext()` reserva primer l'element amb `FiscalQueueRepository::claimNext()`, i la reserva executa `ATTEMPTS = ATTEMPTS + 1`. Només **després** de reservar, validar el payload i executar el preflight UC-005 es pot iniciar `AeatSubmissionAttemptRepository::begin()` i fer `AeatTransport::send()`.

Quan la font fiscal és no admissible, el comportament proposat #381 és `REVIEW` + incidència, sense `begin()` ni HTTP. Però el comptador de reserves de `fiscal_queue` pot haver augmentat. Els informes i alertes han de distingir **reserves / intents persistits / peticions HTTP reals**. No canviar l'algorisme de reintents compartit sense revisió de la UC-009.

## Reforç dels tests DRAFT #381

El test MySQL `testOrphanRectificativeNeverReachesAeatTransport()` de `sif/tests/Integration/FiscalQueueProcessorTest.php` ara construeix el worker amb el **repositori real** `AeatSubmissionAttemptRepository`; exigeix `REVIEW`, 1 incidència, `transport.calls = 0` i `COUNT(*) = 0` a `aeat_submission_attempt` per a la cua. Això elimina un fals positiu anterior: el test usava `attempts = null` i, per tant, no podia verificar que el repositori no fos invocat.

La mateixa DRAFT separa:
- `SifException` de font fiscal no admissible → incident `UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED`.
- Errors tècnics inesperats (`Throwable`): `REVIEW` igualment, però incident `UC005_SOURCE_PREFLIGHT_TECHNICAL_FAILURE`, sense atribuir erròniament un rebuig de l'original a l'AEAT.

Hi ha 3 tests de contracte **estàtics** a la branca. Revisió del contingut real dels sis fitxers afectats de #381: **12/12 assertions estructurals satisfetes** (ordre guard–ledger–transport, comportament declarat d'incidències i wiring dels runners). **No equival a cap test d'execució del worker.**

## Planificació de prova abans de merge

1. Entorn dedicat `SIF_ENV=test`, DSN MySQL local cap a `sif_test*`, amb `pdo_mysql`, `mbstring` i `openssl`. `TestDatabase::fresh()` aplica migracions i buida taules; **mai** executar-lo en dades reals ni altres bases.
2. Executar `php sif/tests/run-uc005-aeat-guard-fakepdo-unit.php`: ara **19 casos definits** a main, no hi ha constància de la suite completa executada després de #389.
3. Executar `php sif/tests/run-uc005-tests.php` sobre la DRAFT #381 i les suites UC-009 concurrents; comprovar R1 òrfena, original REJECTED, ACCEPTED i ACCEPTED_WITH_ERRORS, error SQL inesperat, duplicats, stale-lock i HOLD.
4. Per cada escenari, inspeccionar `fiscal_queue`, `aeat_submission_attempt`, `errors_verifactu`, document d'auditoria i el comptador de crides d'un `AeatTransport` **fals**; cap sol·licitud externa fins a TEST/PRE aprovat.
5. Validar concurrència i cadena fiscal global: els `REVIEW` han de bloquejar la continuació fins a conciliació, sense reintents automàtics de lliurament remot incert.
6. Si la #366 i #381 s'integren eventualment, reconciliar `run-uc005-tests.php` i `.github/workflows/uc005-rectification.yml` sense perdre cobertura d'altres UC.

**Evidència actual:** comprovacions estructurals = sí; PHP executat en aquest lot = **no**; MySQL 8/CI/transport/AEAT = **no acreditats**. Els workflows consultats poden acabar amb `failure` i `steps=[]`; no atribuir-ne la causa al PHP sense logs.
