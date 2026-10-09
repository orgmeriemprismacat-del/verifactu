# UC-063 — Evidència real d'execució PHP unitària (2026-10-09)

> **Evidència històrica vinculada a SHA, no a l'HEAD actual (09/10/2026):** la sortida de 9 PASS acredita el servei blob `20264fcb555bc6161f3134b0247cef330f93403b` i els tests blob `ca9b27db5d39808513e8a7f55c208da8093abbe2`. Posteriorment, la PR #293 ha afegit una comprovació exacta de `DS_ORDER` (servei blob `48808f7c52d5c580fd79f618850d70ab1854d137`) i **dues proves simulades addicionals** (blob `3e78bf13dcc7e812e4c607bd4d792df37c3611a9`). **Encara NO consta l'execució del runner de 11 proves sobre aquests blobs nous**. Vegeu [06](06-collisio-ds-order-collation-2026-10-09.md).


**Àmbit:** correcció de recuperació de cursa `DS_ORDER` a la [PR #293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293), en branca `audit/uc-063-race-ds-order-2026-10-09`. **Estat validat: 9 proves simulades PASS; MySQL/InnoDB i E2E PENDENTS.**

## Identitat de l'entorn i procediment

- Entorn: PHP CLI **8.4.24** amb extensió **PDO disponible**, però **sense `pdo_mysql`** ni servidor MySQL. Execució local, temporal i aïllada, sense accedir a dades o sistemes externs.
- Es van recuperar amb el connector GitHub els fitxers necessaris del **mateix HEAD de la PR #293**. Es van reconstruir en una jerarquia local `sif/`, conservant el contingut exactament. **No es va fer `git clone` del repositori sencer**: l'execució és una còpia local exacta dels fitxers requerits, no una execució de tot el checkout o de tota la suite SIF.
- Per assegurar equivalència byte a byte, abans d'executar la suite es va comprovar `git hash-object` dels 9 fitxers locals i comparar-lo amb el **blob SHA** retornat per GitHub. Els nou van coincidir.
- Després: `php -l` de cada fitxer i `php sif/tests/run-uc063-offline.php`. El doble `PDO` injecta errors SQL simulats: **no prova MySQL, bloquejos reals ni transaccions concurrents**.

### Inventari i SHA verificats

| Fitxer | SHA (Git blob) |
| --- | --- |
| `sif/src/Service/RedsysPaymentIntentService.php` | `20264fcb555bc6161f3134b0247cef330f93403b` |
| `sif/src/Repository/RedsysPaymentIntentRepository.php` | `6ae977bf6e9cfb4ce0a0c2eaac38965abfa91414` |
| `sif/src/Service/CourseIntentSnapshotValidator.php` | `eeaffe05d9dc9a6b36dc6ad4cf13a671282179b4` |
| `sif/src/Domain/UuidGenerator.php` | `7576a02193023ac92b6385964a7a40986fac3d23` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` |
| `sif/tests/Support/Assert.php` | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |
| `sif/tests/Unit/RedsysPaymentIntentRecoveryUnitTest.php` | `ca9b27db5d39808513e8a7f55c208da8093abbe2` |
| `sif/tests/run-uc063-offline.php` | `68fe04921d2509f903bdf5b383d0be6e481f5f6` |

**Línia de sortida del lint:** `php -l` PASS **9/9 fitxers**, incloent el servei real i la versió definitiva de **nou** tests.

## Resultat de la prova unitària real

Comanda executada en la còpia temporal: `php sif/tests/run-uc063-offline.php`.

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
9 passed, 0 failed
```

## Limitacions, classificació i portes de lliurament

**VALIDAT amb proves reals (simulació de driver):** la lògica de servei, el repositori, la semàntica de l'error SQL (SQLSTATE i errno), la relectura `FOR UPDATE` des del servei amb un doble PDO, el conflicte 409, l'UUID i estat de l'intent reutilitzat i la no exposició del snapshot al contracte públic.

**NO VALIDAT:**
- La transacció `REPEATABLE READ`, el comportament real d'InnoDB quan dos processos fan `INSERT` simultanis, deadlocks, timeouts, `FOR UPDATE` real i el segon `SELECT` sobre dues connexions a MySQL.
- Tests T04/T05 d'integració a `sif/tests/Integration/RedsysPaymentIntentTest.php` i suite `sif/tests/run-tests.php`, que requereix `pdo_mysql` i base destructible de test `sif_test*`.
- Regressió E2E Redsys real per CURS/PACK/GRUP/REGAL/USOC, callback/worker, paritat de desplegament i compatibilitat completa amb PR #227/#240/#211/#267.
- GitHub Actions: diversos checks continuen en `failure`; els jobs i logs no han proporcionat diagnòstic fiable. **La prova local unitària és evidència suplementària, no CI verd.**

**Decisió:** PR #293 **DRAFT** i **NO-GO** de merge/desplegament fins a executar proves MySQL aïllades, regressions per canals i resoldre el gate CI/qualitat. **No s'han executat consultes contra producció ni modificat `original/` o `codi-drive/`.**
