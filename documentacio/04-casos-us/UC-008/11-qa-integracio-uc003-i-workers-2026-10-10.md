# UC-008 — Integració controlada amb UC-003 i workers: snapshot QA 10/10/2026

Aquest fitxer documenta **una branca de verificació, no una PR per fusionar a main ni un desplegament**.

Branca: `integration/uc008-uc003-atomic-journal-qa-2026-10-10`. Primer commit de combinació: `253f56389320c2ca84a494ad8795c7a81062af5a`; posterior combinació de privacitat `873f762cc6ed38f348e77e7219994221cc852264`; incorporació documental `97b5e2f1e6399a61d55e5f8b2943714cb978b063`.

## Origen i política de resolució

| Candidata | Abast preservat | Decisió |
|---|---|---|
| [PR #340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) | Fencing `LOCKED_BY + ATTEMPTS`, resultat fiscal complet, `runOneForDsOrder` i els tests | És la **base del worker Redsys**, no substituir per la #401 |
| [PR #358](https://github.com/orgmeriemprismacat-del/verifactu/pull/358) | `IncidentRepository::openDetailedWithJournal()`, test rollback/actor/idempotència, `IncidentActionRepository` current read | Afegit com a pare Git de fusió; no canvia AEAT |
| [PR #416](https://github.com/orgmeriemprismacat-del/verifactu/pull/416) | Crida atòmica des del worker **ja fenced** i tests d'historial | Conservada sobre #340 |
| [PR #373](https://github.com/orgmeriemprismacat-del/verifactu/pull/373) | Projecció `list/view` per ocultar claus i hashes, tests lector/gestor | Combinar **per mètodes**, sense sobreescriure `open()` de #358 |
| [PR #402](https://github.com/orgmeriemprismacat-del/verifactu/pull/402) | `FiscalDocumentJobProcessor::openTerminalIncident()` amb OPEN i tests | Superposició sense col·lisió amb #340/#358/#373 |
| [PR #401](https://github.com/orgmeriemprismacat-del/verifactu/pull/401) | Candidata inicial d'OPEN sobre worker antic | **No fusionar**: substituïda funcionalment per #416 per no perdre fencing |

El fitxer `sif/src/Service/IncidentLifecycleService.php` s'ha reconstruït seleccionant `list()`, `view()`, `publicIncident()` i `publicAction()` de #373, mentre que `open()` i la resta de mètodes provenen de #358, sense modificar mètodes d'assignació ni resolució. Git blob de la versió reconciliada: **`778db632006dd145664196d161cc849398c0fc8e`**.

## Identificadors de runtime del snapshot combinat

| Codi PHP | Git blob SHA |
|---|---|
| `sif/src/Service/RedsysCallbackWorker.php` | `1f98f973feb9e4025bca17912829970a1106435f` |
| `sif/src/Service/FiscalDocumentJobProcessor.php` | `fc5088fc20cca114aacdb6e09e4089334f33200f` |
| `sif/src/Repository/IncidentRepository.php` | `5d552c5e38661262b9d1ceba48f81ee6e151623f` |
| `sif/src/Repository/IncidentActionRepository.php` | `2fa1da66d59a2b912a0554f17024db6002812435` |
| `sif/src/Service/IncidentLifecycleService.php` | `778db632006dd145664196d161cc849398c0fc8e` |

## Contractes revisats en el snapshot

**25/25 comprovacions estàtiques PASS** sobre GitHub (`fetch_file` del ref QA), agrupades en:
- Integritat UC-003: excepció stale, DS_ORDER dirigit, comprovació factura/cobrament abans de PROCESSED, fencing de generació.
- UC-008: OPEN atòmic en les dues vies de worker i en `IncidentRepository::open()`, titularitat de transacció, idempotència `FOR UPDATE`.
- Capa SIF: `IncidentLifecycleService::open` utilitza la nova API, mentre que `list/view` projecten només dades públiques per rol autoritzat.
- Proves versionades de worker Redsys, worker documental, rol auditor, rollback, journal i concurrència. Els fitxers i les assercions existeixen en el mateix snapshot.

**Això només acredita compatibilitat de font: NO demostra execució de PHP lint, MySQL, concurrència o endpoints.**

## Gate reproduïble pendent

```bash
# En checkout exclusiu de la branca QA
git switch integration/uc008-uc003-atomic-journal-qa-2026-10-10

php -l sif/src/Service/RedsysCallbackWorker.php
php -l sif/src/Service/FiscalDocumentJobProcessor.php
php -l sif/src/Service/IncidentLifecycleService.php
php -l sif/src/Repository/IncidentRepository.php
php -l sif/src/Repository/IncidentActionRepository.php
php -l sif/tests/Integration/RedsysCallbackWorkerTest.php
php -l sif/tests/Integration/FiscalDocumentJobProcessorTest.php

php sif/tests/run-uc008-atomic-contracts.php
php sif/tests/run-uc008-read-projection-unit.php
```

Les proves d'integració del `sif/tests/run-tests.php` exigeixen MySQL 8 de test aïllat, `SIF_ENV=test` i DSN controlat. **`TestDatabase::fresh()` és destructiu per a la BD de TEST**. Mai PRE/PROD. Planificar proves de:
1. Dues connexions simultànies, col·lisió d'idempotència i `FOR UPDATE`.
2. Claim Redsys recuperat per un worker nou: vell no pot marcar INCIDENT ni crear `OPEN`.
3. Retry del mateix job: una incidència, un `OPEN` i un UUID estable; rollback de `markIncident` si falla l'alta.
4. Job fiscal terminal ERROR per renderer o lease: un `OPEN`, no duplicat després de recovery.
5. Rols SIF_ADMIN/AUDITOR_FISCAL: `list/view` no exposen hashes, però la persistència interna segueix intacta.
6. Regressió UC-003, UC-004, UC-006/014 i proves SIF general després d'absorbir les correccions compartides.

La CI GitHub Actions segueix sense executar passos als jobs observats. La [PR #399](https://github.com/orgmeriemprismacat-del/verifactu/pull/399) documenta una execució sintètica externa amb fallades encara pendents, que **no acredita aquest snapshot QA**.

## Ordre d'integració final (NO-GO actual)

1. Resoldre i validar #340 + #358 contra main actual, incloent el seu overlap amb altres UCs; fusionar només quan els tests exigits siguin reproduïbles.
2. Incorporar el canvi de #416 sobre el worker amb fencing definitiu de #340, sense aplicar directament #401.
3. Reconciliar #373 per mètodes amb `IncidentLifecycleService::open()` de #358; validació explícita del fitxer resultant.
4. Aplicar #402 després de l'API d'alta; regressions UC-004.
5. Integrar #315 + #347 (frontera intranet/panell) amb proves PRE, HMAC, rols, CSRF, HTTPS i deep links.
6. Revalidar la matriu de traçabilitat UC-008 ACTUAL/FINAL i evidències; només llavors considerar el GO de cutover.

**NO MERGE d'aquesta branca QA en bloc.** Evitar substitucions de fitxers de UCs paral·leles, backfill automàtic, resends AEAT, callbacks Redsys reals o proves destructives fora TEST.
