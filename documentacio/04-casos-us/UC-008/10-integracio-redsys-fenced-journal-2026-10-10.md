# UC-008 × UC-003 — OPEN atòmic al worker Redsys amb fencing preservat

Data: 10/10/2026. **Origen de la branca:** `fix/uc-003-redsys-fencing-result-2026-10-09`, HEAD de [PR #340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) `0a5b595bd495530c4d772d3f2cd651af6b6f04f4`.

**Segona dependència obligatòria:** [PR #358](https://github.com/orgmeriemprismacat-del/verifactu/pull/358) (`IncidentRepository::openDetailedWithJournal()`). Aquesta branca no inclou la implementació del nou mètode i **no s'ha de fusionar ni executar independentment de #358**. Substitueix com a candidat d'integració la [PR #401](https://github.com/orgmeriemprismacat-del/verifactu/pull/401), que es basa en el worker de `main` sense fencing de la #340.

## ACTUAL vs FINAL proposat

A la #340 el worker `RedsysCallbackWorker::moveToIncident()` registra el canvi de la cua amb `markIncident($db, $id, $message, $lockedBy, $attempts)`, després escriu a `errors_verifactu` amb `openDetailed()`, però **no crea cap entrada `sif_incident_action.OPEN`**.

El canvi acotat a `sif/src/Service/RedsysCallbackWorker.php` (3 línies noves) és:

- `openDetailed($db, [...])` → `openDetailedWithJournal($db, [...], ['actor_id' => 'redsys-callback-worker', 'actor_role' => 'SYSTEM'])`.
- `markIncident` conserva `LOCKED_BY` i `ATTEMPTS`, amb `StaleRedsysJobClaimException` abans de l'alta: una lease aliena no pot generar journal.
- `beginTransaction`, `commit` i `rollBack` del worker es mantenen. El mètode de #358 reutilitza la transacció activa sense fer commit: el claim, l'incident i l'acció OPEN s'han de confirmar o revertir junts.
- Cap modificació a `runOneForDsOrder`, `assertCompletedResult`, regla `PROCESSED` factura+cobrament, `markRetry`, entrada signada, representacions fiscals, configuració, esquema o migracions.

## Tests ampliats sobre la suite original de #340

`sif/tests/Integration/RedsysCallbackWorkerTest.php` preserva les proves de fencing i resultat terminal. S'han afegit asserts de:
- Conversió a incidència: una acció `OPEN` amb `INCIDENT_ID` coherent, `ACTOR_ID=redsys-callback-worker` i `ACTOR_ROLE=SYSTEM`.
- Error de factura al crear: `markIncident` revertit, cap incidència i **cap journal**.
- Reprocessament: mateix incident_id i UUID, **una sola acció OPEN**.
- Claims obsolets: no s'obre cap incident i **cap acció OPEN**, sense tocar `LOCKED_BY/ATTEMPTS` del propietari vigent.

Aquestes proves requereixen un MySQL 8 de proves explícit i exclusiu. `TestDatabase::fresh()` és destructiu sobre la BD de test i no es pot executar amb PRE/PROD. **No s'han executat els tests d'integració d'aquest snapshot.**

## Validacions i protocol de fusió

1. Verificar/validar i integrar primer les PR #358 (journal atòmic) i #340 (fencing), en qualsevol ordre sempre que el segon merge preservi els mètodes del primer.
2. Comprovar el `main` resultant i aplicar després només el diff específic d'aquesta branca sobre els dos fitxers del worker i les seves proves; **NO** substituir-los amb el snapshot de #401.
3. Executar `php -l` als dos fitxers del canvi real, tests Redsys/MySQL de les UC-003/008, dos workers amb reclamació de lease, reprocessament, retorn de resultats terminals i regressions UC-006/014.
4. Preservar la traçabilitat de la PR #401 (candidata inicial) i evitar fusionar-la en bloc.
5. Revisar evidències E2E en entorn PRE controlat, amb secrets/roles configurats; sense reenviar callbacks ni factures reals per provocar fallades.

**NO-GO:** fins a proves executades i verificació de la integritat del `main` final; GitHub Actions continua retornant jobs sense passos per limitació operativa, i l'entorn CLI disponible no acredita encara MySQL.
