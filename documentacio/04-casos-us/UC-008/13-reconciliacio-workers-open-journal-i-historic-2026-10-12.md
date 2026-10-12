# UC-008 — OPEN journal als workers i diagnòstic d'històric

**Data:** 12/10/2026 · **Font de veritat:** GitHub · **Origen:** #615, que consolidava #401/#402/#446. **Base reconciliada:** main del 12/10/2026, sense portar els seus fitxers obsolets de manera integral. **Estat de decisió (12/10/2026):** integració a `main` autoritzada expressament tot i el CI GitHub Actions no operatiu. **NO-GO de desplegament** fins a proves MySQL i regressions, independentment de la fusió.

## Regla aprovada

Cada alta **nova** d'`errors_verifactu` ha de generar exactament un `sif_incident_action` amb `ACTION_TYPE=OPEN`, `NEW_STATUS=OPEN`, actor d'origen i rol adequat. Incidència i OPEN s'escriuen en **una única transacció**; cap commit dins el repositori quan el worker ja controla la transacció. Reexecutar la mateixa clau idempotent amb el mateix payload reutilitza la incidència, sense duplicar OPEN; una clau amb payload incompatible s'ha de rebutjar.

## Deltes recuperats de #615 sobre main actual

| Productor | Camí d'obertura | Actor | Àmbit transaccional |
| --- | --- | --- | --- |
| `RedsysCallbackWorker::moveToIncident` | Callback funcional en INCIDENT | `redsys-callback-worker / SYSTEM` | `markIncident` + alta + OPEN sota transacció del worker |
| `FiscalDocumentJobProcessor::openTerminalIncident` | Document ERROR / recuperació de jobs terminals | `fiscal-document-worker / SYSTEM` | alta + OPEN sota `TransactionRunner` |
| `FiscalQueueProcessor::recoverStaleLocks` | PROCESSING obsolet a REVIEW | `sif-aeat-worker / SYSTEM` | estat de cua + alta + OPEN sota `TransactionRunner` |
| `FiscalQueueProcessor::integrityFailure` | PAYLOAD invàlid a DEAD_LETTER | `sif-aeat-worker / SYSTEM` | estat de cua + alta + OPEN sota `TransactionRunner` |
| `FiscalQueueProcessor::failure` | reintents esgotats a DEAD_LETTER | `sif-aeat-worker / SYSTEM` | estat de cua + alta + OPEN sota `TransactionRunner` |
| `FiscalQueueProcessor::reviewHold` | entrega incerta a REVIEW | `sif-aeat-worker / SYSTEM` | HOLD/intent incert + alta + OPEN sota `TransactionRunner` |

`IncidentRepository::openDetailedWithJournal()` ja existeix al `main` verificat, amb commit propi només quan no existeix transacció del caller. No traslladar documentació antiga que declari #358 pendent: no reflecteix l'estat actual.

**Matís:** `FiscalDocumentJobProcessor` grava el job terminal ERROR i obre la incidència en transaccions separades; un recuperador de jobs ERROR sense incidència cobreix aquesta eventualitat. El requisit **incidència + OPEN** és atòmic, però **job ERROR + incidència** no és una única transacció. Revisar aquesta distinció si s'exigeix una invariant més forta.

## Validació obligatòria abans de merge

1. PHP `php -l` dels tres workers, tests i runner; contracte sense BD `php sif/tests/run-uc008-aeat-worker-journal-contract.php`.
2. Suite MySQL 8 sobre una base **local i exclusiva `sif_test*`**, `SIF_ENV=test`; `TestDatabase::fresh()` elimina dades de test. Comprovar Redsys, document, quatre camins AEAT, rollback i replay.
3. Preservar el guard fiscal abans d'AEAT HTTP i de `AeatSubmissionAttempt` (PRs #381/#541 o versions integrades), així com evidència, intents, fencing, no reenviament automàtic en REVIEW, i els tests UC-003/004/005/009.
4. Revisar evidències de GitHub Actions; un job `failure` amb `steps=[]` no prova una fallada funcional ni acredita un PASS.
5. PRE només després dels checks locals; no executar proves destructives ni reenviaments a AEAT contra PRE/PROD.

## Històric — decisió de diagnòstic, NO autorització de backfill

`openDetailedWithJournal()` **no** escriu OPEN en una incidència reutilitzada que ja existia sense journal. No confondre aquest comportament intencionadament conservador amb una correcció retrospectiva.

SQL disponible: `sif/database/diagnostics/2026_10_12_uc008_missing_open_journal_readonly.sql`. Conté exclusivament `SELECT` per censar:
- incidències sense cap acció de journal;
- incidències amb accions posteriors però sense OPEN;
- OPEN duplicats;
- primer esdeveniment posterior sense obertura enregistrada.

**Decisió pendent, condicionada a resultats reals de DEV/TEST/PRE i, amb autorització, PROD:** determinar si cada buit és preexistent, de migració o posterior a la implantació del codi corregit. Preservar `CREATED_AT` original, `ESTAT` i historial. Qualsevol assentament de reparació ha d'identificar explícitament la data **real del backfill**, el responsable, l'origen i la justificació; mai falsejar un OPEN passat ni crear una factura/registre fiscal/intent AEAT. Sense recompte real ni autorització separada, **cap DML històric**.

## Evidència de la decisió de fusió (12/10/2026)

- GitHub Actions continua amb jobs `failure` sense passos visibles; no es considera una execució vàlida de les proves, ni una fallada funcional demostrada.
- Comprovació directa de fitxers de la branca i invariants dels productors: **20/20 checks estàtics PASS** (API transaccional, sis altes, cap crida legacy, actors, asserts de proves, SQL de només lectura i límits de la BD test).
- `main` havia avançat vuit commits respecte de la branca: la comparació de fitxers no mostra solapaments amb els deu fitxers de la correcció; GitHub informa `mergeable=true`.
- PHP 8.4.24 és disponible localment, però no es disposa de `pdo_mysql` ni d'una còpia executable del repositori al mateix entorn: **no** consta `php -l` sobre els fitxers exactes ni suite MySQL real. Proves MySQL, casos de concurrència i E2E pendents.
- **Decisió operativa**: es permet merge de codi a `main`, **sense** autoritzar desplegament a PRE/PROD, reprocessament de cues, enviament real a AEAT ni reparació de dades històriques. Si es detecta incidència en els tests posteriors, s'haurà de corregir abans del desplegament.

## Evidència i estat

- Comparació de #615: 11 fitxers, branca 54 commits enrere en fer la reconciliació. Recuperació limitada a 3 workers, proves i contractes; s'evita substituir codi fiscal nou per versions antigues.
- El `main` inclou `IncidentOpenJournalAtomicTest` i `IncidentConcurrencyTest`; el delta incorpora assertions al Redsys, documents i quatre camins AEAT.
- En aquest punt **no es declara** haver executat MySQL, E2E, preproducció ni cap backfill. Els resultats s'han d'anotar quan hi hagi execució verificable.
