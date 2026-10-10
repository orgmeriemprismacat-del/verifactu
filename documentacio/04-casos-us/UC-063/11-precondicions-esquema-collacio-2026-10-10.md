# UC-063 — Precondicions de base de dades per als tests de col·lació

**Data:** 10/10/2026 · **PR:** [#293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293) · **Estat:** prova escrita / integració MySQL pendent · **NO-GO**.

## Problema de qualitat de prova

La UC-063 prova que una cerca MySQL case-insensitive de `DS_ORDER` **no** autoritza reutilitzar un identificador que difereixi en bytes. Aquesta prova depèn d'una configuració real, no només del codi PHP. Si un entorn de prova migrat tingués una altra col·lació o un motor diferent, el mateix test ja no demostraria el comportament que diu cobrir.

La migració de referència `sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql` defineix literalment:

```sql
DS_ORDER VARCHAR(40) NOT NULL,
UNIQUE KEY uq_redsys_intent_ds_order (DS_ORDER)
-- ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

## Canvi implementat en PR #293

A `sif/tests/Integration/RedsysPaymentIntentTest.php` (blob **`8f9dfb6cdd3aee26b866723c64787e4e4765a36f`**), s'ha afegit el helper `assertRealDsOrderSchema(PDO $db)` i s'invoca **immediatament després de `TestDatabase::fresh()`**, abans dels primers INSERT, en dues proves:

- `testCaseInsensitiveDsOrderIndexMustNotReuseDifferentCase` — conflicte amb una intenció existent.
- `testConcurrentCaseInsensitiveDsOrderCollisionIsConflict` — conflicte amb snapshot `REPEATABLE READ` antic i dues connexions.

El helper llegeix `INFORMATION_SCHEMA.COLUMNS` i `INFORMATION_SCHEMA.TABLES`, condicionat per `TABLE_SCHEMA = DATABASE()`. S'exigeix:

| Invariant | Valor exigit | Motivació |
| --- | --- | --- |
| Col·lació efectiva de `DS_ORDER` | `utf8mb4_unicode_ci` | Precondició del conflicte de caixa |
| Motor efectiu de `redsys_payment_intent` | `InnoDB` | Reproducció de `REPEATABLE READ` i `FOR UPDATE` |

Si algun invariant no es compleix, el test **falla explícitament**, en comptes d'atribuir equivocadament el resultat a la correcció de `sameIntent`. El servei productiu i la migració **no han canviat**; la detecció és a la prova.

## Traçabilitat

| Aspecte | Estat |
| --- | --- |
| Comparació de codi/migració i assercions del helper | **Verificat estàticament** |
| Helper afegit a dues proves MySQL | **Implementat a la branca** |
| `sif/tests/run-uc063-mysql-races.php` | Manté **7 proves** (6 Redsys genèriques i 1 PACK) |
| PHP 8.4 amb PDO simulat (11 mètodes) | **11/11 PASS**, evidència històrica [07](07-evidencia-runner-11-tests-2026-10-09.md), servei i tests unitari sense canvis |
| MySQL 8.4/InnoDB: motor, col·lació, 7 proves | **NO EXECUTAT / NO VALIDAT** en aquest entorn |
| Workflow GitHub Actions PHP/MySQL | **Checks fallits sense passos ni logs diagnòstics**, no inferir execució dels tests |
| Regressions comercials CURS/PACK/GRUP/REGAL/USOC, callbacks i E2E | **Pendents** |

**Acceptació abans de merge:** executar set proves MySQL en una base local descartable `sif_test*`, registrar `SELECT VERSION()`, resultat d'`INFORMATION_SCHEMA` i stdout verificable (7 PASS, 0 FAIL), solucionar o diagnosticar el gate CI, i completar regressions intercanal. **PR #293 continua en DRAFT, no fusionar ni desplegar.**
