# UC-020c · Proves del snapshot compost ACUM1 WEB → PAY/SIF

**Data:** 17/10/2026 · **PR:** #978 · **Referència:** [dossier de custòdia composta](../../04-casos-us/UC-020/2026-10-17-contracte-snapshot-acum-immutable.md). Codi publicat en draft sense merge, sense execució SQL ni facturació real.

## Execució nativa confirmada

`php sif/tests/Offline/Uc020cStackedSnapshotReaderOfflineTest.php` amb **PHP CLI 8.4.24**, base PDO simulada sense connector de xarxa ni dades d'alumnes: **11/11 PASS**.

| Font exacta | Git blob remot = local `git hash-object` | `php -l` |
| --- | --- | --- |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` | PASS |
| `sif/src/Repository/TemporalCourseStackedSnapshotReader.php` | `05329480bb25496a970ad8c8b144df008e37f5c6` | PASS |
| `sif/tests/Offline/Uc020cStackedSnapshotReaderOfflineTest.php` | `4c394ee2ad772a32e90fda5666e6ca30fddad6d0` | PASS |

El test comprova una fila immutable única, bind per `ID_INSC`, SELECT-only sense catàleg mutable, manca de prova, files duplicades, ID invàlid i errors de `prepare`/`execute` amb conflicte 409. **Defecte trobat i resolt durant la prova:** el doble `PDOStatement::fetch` retornava `null` després de l'última fila, però PDO real retorna `false`; el doble ha estat corregit a GitHub i reexecutat amb els SHA indicats. No s'ha fet cap consulta MySQL real.

## Evidència estàtica sobre els blobs GitHub

- 26/26 inspeccions de contracte **PASS** sobre l'estat revisat: taula WEB PK, triggers `UPDATE/DELETE`, comptabilitat aritmètica, ordre de dos INSERT, relectura `FOR UPDATE`, absència de COMMIT propi, emmagatzematge dels dos fingerprints, comparació amb `inscripcions.A_PAGAR`, codi en manifest WEB/PAY, tests i gate acumulat encara OFF.
- 15 comprovacions addicionals **PASS** sobre la migració i diagnosi agregada `2026_10_17_uc020c_stacked_snapshot_postmigration_readonly.sql`. Les comprovacions estàtiques se solapen: **no se sumen com si fossin execucions PHP**.
- `web/tests/uc020c_stacked_source_contract_test.cjs` es troba versionat i inclòs al preflight i CI; s'ha comprovat la seva sintaxi JS des del text GitHub. **No consta execució nativa Node sobre checkout complet.**

## Proves versionades encara pendents d'execució nativa

```bash
php -n web/tests/uc020c_stacked_writer_mysqli_offline_test.php
php sif/tests/Offline/Uc020cStackedSnapshotParityOfflineTest.php
php sif/tests/Offline/Uc020cStackedSnapshotReaderOfflineTest.php
node web/tests/uc020c_stacked_source_contract_test.cjs
node sif/scripts/preflight-uc020c-code-release.cjs
```

La primera prova invoca el **writer PHP real**, un simulador mysqli i verifica inserció de dos snapshots, net temporal de 80 €, net final de 72 €, fallo del segon INSERT i propagació a rollback UC-107. La segona executa WEB i SIF reals amb hash compost i alteracions sintètiques. **Els resultats d'aquestes dues proves i del preflight complet encara NO estan acreditats com a PASS** en aquesta continuació.

## Condicions de verificació en DEV/PRE (NO EXECUTADES)

1. DDL i `PRIMARY KEY(ID_INSC)` de la taula temporal original i la composta, triggers exactes de bloqueig, privilegis WEB només INSERT/SELECT, PAY SELECT i cap DROP/TRUNCATE per usuaris d'aplicació.
2. Dues connexions MySQL 8 amb CAS de promoció única #967 i bloqueig de la mateixa matrícula, verificació d'un sol càrrec i un sol rebut; fallada al segon INSERT ha de revertir la matrícula, `USED`, les dues proves i UC-107 sense deixar residus.
3. Confirmació de preu quan `ACUM=0` canviï de 80 € a 90 €. `ACUM=1` amb 100 − 20 − 8 ha de produir 72 €, dues procedències comercials i dues línies de reducció al PAY.
4. Recuperació de notificació Redsys duplicada o tardana, fraccionament, factura/PDF/QR/XML i AEAT sota la classificació fiscal aprovada, sense dades personals en logs de debug.

**NO-GO declarat:** encara falta el productor CAS #967, la reconciliació amb PriceGuard/preview #963, la connexió controlada al lector fiscal i l'aprovació de test d'entorn. La classe fiscal final continua rebutjant snapshots amb components temporals fins a tenir origen WEB autèntic. No desplegat, no fusionat, cap SQL real ni flags activats.
