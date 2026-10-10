# UC-108 — Classificació dels errors de COMMIT, ROLLBACK i RELEASE_LOCK

**Data:** 10/10/2026. **Branca:** `fix/uc-108-atomic-outcome-2026-10-10`.
**Estat:** codi de frontera + proves locals; sense MySQL real ni endpoint activat. **NO-GO de persistència.**

## 1. Troballa sobre codi real

La implementació fusionada a #336 (`web/Uc108AtomicEnrollment.php`, blob anterior `20ef20a1ddde1070ab98d99ab3a5651b93602fc1`) deixava que l'excepció de `releaseNamedLock` en `finally` ocultés un error anterior i no diferenciava un `commitTransaction` incert d'una reversió segura. El risc augmenta quan es connecti l'INSERT i outbox: un resultat ambigu NO es pot reintentar automàticament.

`codi-drive/web-actual/ConnexioBBDD_PreparedStatment.php` (blob `bd0b05e6bfabd748a024fb8ecc2b69720e6327d0`) té `reserveNamedLock`, `commitTransaction` i `rollbackTransaction`, però el seu `releaseNamedLock` és `void` i no valida el retorn `RELEASE_LOCK()`. La frontera pot detectar una excepció o un `false` explícit, però **no** pot detectar un alliberament silenciós fallit d'aquesta dependència. No es modifica `codi-drive/` ni la classe compartida fins a una auditoria transversal.

## 2. Correcció DESENVOLUPADA, semàntica d'errors

A `web/Uc108AtomicEnrollment.php` s'incorpora `Uc108AtomicOutcomeException`, amb atribut `outcome` tipificat i causa original a `getPrevious()`. El camí de retorn queda fora del bloc de neteja: no es retorna èxit fins que COMMIT i l'intent d'alliberament del lock han finalitzat sense error observable.

| Circumstància observada | Outcome | Política futura |
|---|---|---|
| `commitTransaction` llança o retorna `false` | `COMMIT_OUTCOME_UNKNOWN` | No repetir alta a cegues; reconciliar per identitat/idempotency key |
| `rollbackTransaction` llança o retorna `false` | `ROLLBACK_UNCERTAIN` | Revisió DB/estat transaccional |
| COMMIT correcte però `releaseNamedLock` llança o retorna `false` | `COMMITTED_RELEASE_FAILED` | Pot estar confirmat; no reenviar notificacions ni repetir mutació |
| Fallada principal i després fallada d'alliberament | `FAILED_RELEASE_FAILED` | Conservar causa original, intervenció/reconciliació |
| Fallada de lock o de begin | Excepció propagada i neteja si el lock s'ha adquirit | Cap callback d'alta |

La classificació és una garantia **del codi candidat davant dels resultats observables de la dependència**, NO una prova que el servidor MySQL real es comporti exactament igual. En especial, no s'afirma que `ROLLBACK_UNCERTAIN` signifiqui escriptura aplicada.

## 3. Evidència executable

- `web/Uc108AtomicEnrollment.php`, blob validat byte-a-byte `37bb090c854dd3427bda6579e513a9531dae5b83`, PHP 8.4.24 `php -l` OK.
- `web/tests/uc108_atomic_outcome_test.php`, blob `ea8199ccb625e91871faadd1027f1f66a8c753d6`: **16/16 PASS**, PHP `php -l` OK; comprova excepcions, retorns `false`, COMMIT ambigu, ROLLBACK ambigu i RELEASE després de COMMIT, i conserva causes.
- `web/tests/uc108_atomic_enrollment_test.php`, blob `7f2312733a1aaa910f51573f66ae2ecc136ddc75`: **22/22 PASS**, regressió original actualitzada per identificar `ROLLBACK_UNCERTAIN` sense perdre la causa.
- `web/tests/run_uc108_backend_boundary_checks.sh`: ampliat per executar els 16 casos junt amb la resta. El runner complet i GitHub Actions no tenen evidència de PASS en aquest tall.
- **Proves efectivament executades en aquest tall: 38/38**, amb falses connexions de DB i sense MySQL real; SHA `git hash-object` locals comparats exactament amb els blobs GitHub.

## 4. UML de la transacció

```mermaid
sequenceDiagram
 participant C as Caller futur
 participant A as Uc108AtomicEnrollment
 participant DB as ConnexioBBDDSTMT
 C->>A: run(db, curs, document, callback)
 A->>DB: GET_LOCK i BEGIN
 A->>DB: Callback de lectura/SQL
 A->>DB: COMMIT
 alt COMMIT falla o és incert
   A->>DB: Intentar ROLLBACK
   A-->>C: COMMIT_OUTCOME_UNKNOWN
 else COMMIT correcte
   A->>DB: RELEASE_LOCK
   alt RELEASE observable falla
     A-->>C: COMMITTED_RELEASE_FAILED
   else Sense fallada observable
     A-->>C: Retornar resultat
   end
 end
 Note over C,DB: No existeix encara callback INSERT ni outbox
```

## 5. Gates NO-GO

Cal verificar `RELEASE_LOCK()` al contracte de la classe compartida en una PR transversal aprovada; executar test amb MySQL real, amb dos clients concurrents i injecció d'errors al commit. Cal també l'inventari DDL de `inscripcions_reptes`, índex normalitzat, semàntica `INSC_CURS`, tractament de replays incerts, outbox durable, mailing i baixa UC-125, confirmació segura i operació de secretaria/Moodle. No actualitzar endpoints ni copiar codi desenvolupat del `codi-drive/` defectuós; sense desplegament.
