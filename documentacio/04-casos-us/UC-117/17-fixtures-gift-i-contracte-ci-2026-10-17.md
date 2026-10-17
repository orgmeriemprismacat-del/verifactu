# UC-117 · GIFT: fixtures SQL acotats i contracte de CI executable (17/10/2026)

**Estat:** comprovacions i codi en [PR #1092](https://github.com/orgmeriemprismacat-del/verifactu/pull/1092), sense merge/desplegament, sense cap dada real. El cas UC117 transversal continua **PARCIAL / NO-GO** i els front #1052/#978 conserven la propietat de UNIQUE/MEETING/temporals.

## Problema corregit

Els tests d'integració UC017/018 exigeixen un GIFT amb **ISSUE** original, i també **CLAIM** original si el titular està assignat. El helper sintètic `CanonicalGiftEventFixture::resetToUnclaimed(PDO)` simulava la pèrdua de titular esborrant **tots** els events `CLAIM` de la BD de proves, sense identificar el dret. Això era massa ampli fins i tot en `sif_test`.

**Ara només els tests poden cridar** `resetToUnclaimed(PDO $db, string $uuidEntitlement)`. Valida un UUID canònic i executa l'eliminació parametritzada per `ACTION='CLAIM' AND UUID_ENTITLEMENT=?`. Rebutja UUID absent/invàlid, preserva els CLAIM d'altres drets i no fa cap reconstrucció de dades operacionals. Les dues proves de `GiftEnrollmentStagerTest` transmeten el UUID obtingut de la seva taula sintètica, i el runner PDO fake s'ha actualitzat per exigir la mateixa consulta acotada. La fixture està sota `sif/tests/`, no és un servei de producció ni una migració.

## Fitxers exactes

| Fitxer | Blob Git a #1092 | Canvi |
|---|---|---|
| `sif/tests/Support/CanonicalGiftEventFixture.php` | `92a923ab42fb9274ce38d6d2f55dd865a9c6e983` | SQL parametritzat, UUID obligatori |
| `sif/tests/Integration/GiftEnrollmentStagerTest.php` | `2241cae00fb355c20b3a72db0d8bd3299c3c88c9` | Dues crides acotades |
| `sif/tests/run-uc117-canonical-gift-fixture-no-db.php` | `208a7ec46b1a7b5d815d99b03368df8454618453` | Protocol PDO fake acotat, segon GIFT preservat |
| `sif/tests/uc117_offline_workflow_contract.cjs` | `4e38ff5666f7e4a904d471f57c8dc36ec0f5890f` | Validacions de CI no-destructives |
| `.github/workflows/uc117-entitlement-ledger-offline.yml` | `f9a9441fd138093e926b45f6f098a6539651e0db` | Arregla cometa sobrant de lint i activa contracte Node |

## Evidència que sí s'ha executat

- **7/7 PASS PHP 8.4.24 local** amb el **fitxer real exacte** `CanonicalGiftEventFixture.php` copiat des de GitHub i contrastat amb `git hash-object = 92a923ab42fb9274ce38d6d2f55dd865a9c6e983`. El harness local fa servir PDO fals i un col·laborador `appendEvent` compatible amb el repositori. Comprova ISSUE/CLAIM, no exposició del titular, no esborrar el CLAIM d'un segon dret, UUID invàlid, rollback del segon event i respecte de transacció externa.
- **11/11 comprovacions estàtiques** sobre les fonts GitHub reals del workflow: rutes i cometes, lints, execució de proves sintètiques, runner MySQL explícit només al lint (sense executar-lo), preservació de la baseline del manifest i `node` contract test.
- `php -l` local del fitxer exacte PASS. La prova del runner `run-uc117-canonical-gift-fixture-no-db.php` està **VERSIONADA PERÒ NO EXECUTADA EN EL CHECKOUT COMPLET**. No donar-li un PASS fictici. La CI de GitHub no acredita asserts quan els jobs retornen `steps=[]`.

## Frontera pendent del cas d'ús

El SIF GIFT disposa ara de camins en branca amb prova immutable `ISSUE→CLAIM→RESERVE→CONSUME` i `RELEASE` explícit. No és codi fusionat ni provat sobre MySQL 8 real. La fixture antiga d'una PR aparcada (#837) no s'ha integrat a cegues; els tests del candidat han estat adaptats sobre main. #1052 i #978 segueixen propietaris del claim, preu i snapshot UNIQUE/MEETING/temporals, i requereixen conciliació del manifest amb #1092.

**Decisió pendent de negoci:** tractament de baixa/restitució, acumular/promocionar per tipologia, transferibilitat i expiració sense caducar matrícula UC106 impagada automàticament. **E2E fiscal i entorn encara NO EXECUTATS**. Sense FTP, DDL, flags, dades, merge ni desplegament.

[Evidència JSON](../../05-proves-i-evidencies/UC-117/2026-10-17-gift-fixture-scoped-evidence.json).
