# UC-008 · Obertura d'incidència amb journal als quatre camins AEAT (10/10/2026)

**Branca de canvi** `fix/uc-008-aeat-worker-open-journal-2026-10-10`; **base expressa** `#358 / 8ce20a8cead1dff79def2743da88370a54633534`, no `main`. PR documental #420 ja fusionada. **Aquest lot NO està desplegat ni autoritzat per a merge directe a main.**

## Objectiu i abast mínim

Una consulta estàtica de `main`, #358, branca QA UC-003/UC-008 i #381 revela quatre camins que obren `errors_verifactu` amb `IncidentRepository::openDetailed()`, però no escriuen `OPEN` a `sif_incident_action`. S'han reemplaçat **només les quatre crides** per `openDetailedWithJournal()` de #358, amb actor explícit `sif-aeat-worker / SYSTEM`. Així el journal i la mutació de la cua queden dins la **mateixa transacció existent** (`TransactionRunner`); la nova API només inicia/commita transacció si no n'hi ha. La persistència efectiva segueix **PENDENT DE PROVA MySQL**.

| Acció | Codi/funció | Canvi candidat | Prova esperada |
| --- | --- | --- | --- |
| Recuperació de lease obsolet | `FiscalQueueProcessor::recoverStaleLocks()` (abans l. 353) | `OPEN` quan `PROCESSING → REVIEW` | `FiscalQueueIncidentJournalTest::testStaleRecoveryWritesOneOpenWithWorkerActor` |
| Payload fiscal immutable invàlid | `FiscalQueueProcessor::integrityFailure()` (abans l. 379) | `OPEN` amb DEAD_LETTER | `testInvalidPayloadWritesCriticalOpenWithAuditActor` (definit, no executat) |
| Reintents exhaurits | `FiscalQueueProcessor::failure()` (abans l. 432) | `OPEN` quan DEAD_LETTER; no duplicar al retry | `testRepeatedDeadLetterKeepsSingleOpenAndSameIncident` |
| Enviament incert / revisió fiscal | `FiscalQueueProcessor::reviewHold()` (abans l. 492) | `OPEN` en la mateixa transacció que HOLD REVIEW | `testUncertainAeatDeliveryWritesReviewOpenWithAuditActor` (definit, no executat) |

Fitxer executable modificat: `sif/src/Service/FiscalQueueProcessor.php`. No s'ha alterat `FiscalQueueRepository`, el transport, els registres fiscals ni les transicions AEAT. No hi ha DDL/migració. Les quatre proves noves segueixen l'autodiscovery de `sif/tests/run-tests.php` i exigeixen la BD local `sif_test*` (el runner és **destructiu per a aquesta BD test**). Els tests d'integritat inclouen corrupció deliberada de `PAYLOAD_JSON` **només sobre test aïllat** i simulació d'una resposta incerta AEAT sense enviament extern. El guard independent `sif/tests/run-uc008-aeat-worker-journal-contract.php` fa vuit comprovacions de font sense BD.

## Transacció FINAL candidata (pendent de validació)

```mermaid
sequenceDiagram
    participant W as FiscalQueueProcessor
    participant TX as TransactionRunner
    participant Q as FiscalQueueRepository
    participant R as IncidentRepository
    participant J as sif_incident_action
    W->>TX: run()
    TX->>Q: REVIEW / DEAD_LETTER segons camí
    TX->>R: openDetailedWithJournal(payload, actor SYSTEM)
    R->>R: openDetailed(clau+payload)
    alt Alta nova
      R->>J: INSERT OPEN en la transacció activa
    else Reintenta mateixa clau i payload
      R-->>TX: reused, no duplicar OPEN
    else Error o clau/payload incompatible
      R-->>TX: excepció
      TX->>TX: ROLLBACK també de l'estat de cua
    end
    TX-->>W: COMMIT/retorn si vàlid
```

## Estat per font i entorn

- **ORIGINAL:** conservar `original/` intacte; no representa aquest worker SIF amb garanties.
- **ACTUAL PRODUCCIÓ:** **NO VERIFICAT**; no hi ha fingerprint de codi/DDL/runtime.
- **DESENVOLUPAT:** els quatre callers originals existeixen en `main`; substitució en branca separada basada en #358, pendent de proves.
- **FINAL:** journal `OPEN` únic i atòmic per cada incidència, amb actor de sistema i deduplicació; revisió de capçaleres històriques sense `OPEN` és **un procediment independent**, mai backfill automàtic.

## Gates i dependències

1. **No merge a main sense #358.** El mètode `openDetailedWithJournal()` no existeix a `main` i s'introdueix a #358.
2. **Reconciliar amb la PR #381 (UC-005/UC-009)**, que modifica el **mateix fitxer** `FiscalQueueProcessor.php` per protegir rectificatives abans de transport. El canvi AEAT d'UC-008 ha de preservar els guards i l'ordre preflight → attempt → HTTP de #381. No substituir tot el fitxer de la #381 per aquest.
3. Validar l'API #358, els `UNIQUE` i la concurrència de `errors_verifactu`/`sif_incident_action` sobre MySQL 8 test. Comprovar rollback de `REVIEW`/DEAD_LETTER si fallés l'`OPEN`, una acció per clau al retry, actor correcte i conservació de l'estat fiscal.
4. Regressió UC-005/009/010 en hold/DEAD_LETTER, dos workers, `aeat_submission_attempt` i transport (zero crides HTTP en HOLD tècnic, camí fiscal positiu intacte).
5. Executar `php -l` dels PHP modificats, `php sif/tests/run-uc008-aeat-worker-journal-contract.php` (sense BD) i la suite `php sif/tests/run-tests.php` **només en `sif_test*` local**; conservar logs, PHP/MySQL, SHA i `SIF_ENV=test`. Investigar CI amb jobs sense passos.
6. PRE `pay-pre/intranet-pre` i evidències UC-008 reals són un gate posterior, no part d'aquesta PR. Mai reprocessar una cua real ni fer enviaments a AEAT des de QA.

**Evidències d'aquesta entrega:** comparació GitHub de base/fitxers i contractes estàtics de font. **No** s'atribueix cap PASS PHP/MySQL ni efecte de desplegament sense haver executat els tests reals. Estat: **CANDIDAT/DRAFT, NO-GO de merge funcional**.

## Validació local SHA-verificada (10/10/2026)

S'han reconstruït **només els dos PHP de test nous** en un entorn local aïllat i se n'ha comparat el `git hash-object` amb el blob retornat per GitHub; els hash coincideixen byte per byte. Amb **PHP CLI 8.4.24**, `php -l` ha retornat **`No syntax errors detected`** per a tots dos:

- `sif/tests/Integration/FiscalQueueIncidentJournalTest.php` — blob `2a1de73746aa1da9622db670c0d8af29e66d000d`.
- `sif/tests/run-uc008-aeat-worker-journal-contract.php` — blob `18e436e855d21d57f9cf9b33d4175eb0a9dcfe62`.

**Limitacions:** no s'ha passat `php -l` al `FiscalQueueProcessor.php` complet, ni s'han executat el runner de 8 contractes PHP ni els 4 tests MySQL; les 11 comprovacions de contingut reportades són comprovacions estàtiques executades contra els blobs de GitHub amb un altre motor. A la PR Draft #446 els cinc checks GitHub Actions es mostren `failure`, però els jobs consultats tenen `steps=[]`; no extrapolar una fallada dels tests.
