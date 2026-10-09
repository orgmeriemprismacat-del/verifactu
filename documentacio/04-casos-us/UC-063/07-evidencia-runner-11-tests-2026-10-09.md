# UC-063 — Evidència d'execució: 11 proves simulades PASS (2026-10-09)

**Tipus de validació:** unitària executable sobre classes PHP originals recuperades de la PR #293, amb PDO simulat. **Resultat real: 11 PASS, 0 FAIL; `php -l`: 9/9 PASS.** Això no acredita MySQL/InnoDB, E2E Redsys, paritat de desplegament ni CI.

## Origen i identitat verificable

Repo: `orgmeriemprismacat-del/verifactu`; branca: `audit/uc-063-race-ds-order-2026-10-09`; PR [#293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293).

L'entorn aïllat no podia clonar el repositori privat per DNS, per tant es van recuperar les **versions exactes dels nou fitxers necessaris** mitjançant el connector GitHub i es van reconstruir en una jerarquia local temporal `sif/`. Abans d'executar, es va comparar el resultat de `git hash-object` de cadascun amb el blob SHA retornat per GitHub. **9/9 coincidències exactes**:

| Fitxer | Git blob SHA verificat |
| --- | --- |
| `sif/src/Domain/UuidGenerator.php` | `7576a02193023ac92b6385964a7a40986fac3d23` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/Repository/RedsysPaymentIntentRepository.php` | `6ae977bf6e9cfb4ce0a0c2eaac38965abfa91414` |
| `sif/src/Service/CourseIntentSnapshotValidator.php` | `eeaffe05d9dc9a6b36dc6ad4cf13a671282179b4` |
| `sif/src/Service/RedsysPaymentIntentService.php` | `48808f7c52d5c580fd79f618850d70ab1854d137` |
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` |
| `sif/tests/Support/Assert.php` | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |
| `sif/tests/Unit/RedsysPaymentIntentRecoveryUnitTest.php` | `3e78bf13dcc7e812e4c607bd4d792df37c3611a9` |
| `sif/tests/run-uc063-offline.php` | `68fe04921d2509f903bdf5b383d0be6e481f5f6` |

**Entorn:** PHP CLI `8.4.24`, extensió PDO activa, **sense driver `pdo_mysql`** ni servidor MySQL. Cap connexió a bases de dades reals, xarxes de pagament o producció. No es va executar el runner destructiu `sif/tests/run-tests.php`.

## Ordres executades i sortida

- `php -l` sobre cadascun dels nou fitxers: **No syntax errors detected**, 9/9.
- `php sif/tests/run-uc063-offline.php` a l'arbre local reconstruït:

```text
[PASS] testEquivalentDuplicateReusesCommittedWinner
[PASS] testDivergentDuplicateBecomesConflict409
[PASS] testDifferentSqlFailurePropagatesWithoutRetry
[PASS] testDuplicateOfDifferentKeyDoesNotBecomeSuccessfulReplay
[PASS] testDuplicateCodeWithNonIntegritySqlStatePropagates
[PASS] testForeignKeyIntegrityErrorDoesNotRecover
[PASS] testChangedFrozenSnapshotBecomesConflict409
[PASS] testReplayReturnsWinnerStatusWithoutPrivateSnapshot
[PASS] testExistingIntentOnFirstSelectNeverInserts
[PASS] testDifferentCaseDsOrderFoundInitiallyIsConflict409
[PASS] testDifferentCaseDsOrderAfterInsertRaceIsConflict409
11 passed, 0 failed
```

## Lectura correcta de la prova

**VERIFICAT amb PHP real i BD simulada:** tractament selectiu de `23000/1062`, propagació d'altres errors, relectura `FOR UPDATE` *simulada*, reús amb el mateix UUID, estat existent, resposta sense snapshot/PII, conflicte 409 quan el payload canvia, i **comparació estricta del `DS_ORDER`** tant a la primera consulta com després d'INSERT col·lident.

**PENDENT MySQL real:** comportament de l'índex `UNIQUE DS_ORDER` amb `utf8mb4_unicode_ci`, test d'instantània antiga amb dues connexions `REPEATABLE READ`, bloquejos, errors genuïns del driver, T04/T05 i les dues proves d'integració afegides de col·lació. Una prova simulada no és una prova de concurrència InnoDB.

**PENDENT de lliurament funcional:** proves de regressió per CURS/PACK/GRUP/REGAL/USOC, API/auth/CSRF per canal, callbacks/worker i Redsys sandbox, i resultats GitHub Actions verificables.

**Decisió:** PR #293 continua **DRAFT / NO-GO** per merge o desplegament. Aquesta evidència substitueix el bloqueig anterior de 11 tests «escrits però no executats», però **no** aixeca els bloquejos d'integració.
