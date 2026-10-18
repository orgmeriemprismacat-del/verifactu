# UC-020/016 — Prova nativa del control de cessió de deute a escola

**Data:** 2026-10-19 · `main@2e896a69ed75921cf65d157b1264f8590341eec5` · PR #1162 DRAFT.

## Fonts exactes

| Fitxer | Blob git SHA |
| --- | --- |
| `sif/src/Service/GroupSchoolPayerTakeoverGuard.php` de `main` | `c31c034ccd613cfd240a8b05cdd900306689e3a0` |
| `sif/src/Service/GroupSchoolPayerTakeoverGuard.php` corregit | `170bd1fdcf6e4c54d202de4e5c953e2852124c8a` |
| `sif/tests/run-uc020-school-payer-guard-pdo-offline.php` | `280876e4cc2aa78818125856ea7c6579eb569a97` |
| `sif/src/Exception/SifException.php` reutilitzat sense canvi | `666b776e462322f5112b52908a178e9a026cc979` |

Els fitxers locals executats i els blobs GitHub s'han contrastat byte a byte mitjançant `git hash-object`.

```sh
php -l sif/src/Service/GroupSchoolPayerTakeoverGuard.php
php -l sif/tests/run-uc020-school-payer-guard-pdo-offline.php
php sif/tests/run-uc020-school-payer-guard-pdo-offline.php
```

**Entorn:** PHP 8.4.24 CLI, Linux, subclasses sintètiques de `PDO/PDOStatement` sense servidor. No obre connexions MySQL, no conté contrasenyes i no crea cap `CHARGE` ni factura.

| Prova | PASS | FAIL | Exit |
| --- | ---: | ---: | ---: |
| Font original | 18 | 28 | 1 |
| Font corregida | **46** | **0** | 0 |
| Sintaxi de font i test | 2 | 0 | 0 |

Les **46 proves** inclouen: identitats positives (3), PROD flag OFF/ON, DEV/TEST esquema absent flag OFF/ON, absència i presència d'assumpció, COMMITTED i estats desconeguts, `PARTICIPANTS_JSON` correcte i malformat, rebut antic amb un `CHARGE` confirmat o zero/dues entrades, `PDO::query=false`, excepcions, `fetchColumn=false` de DB i descoberta, `PDO::prepare/execute=false`, excepcions PDO al ledger, `fetch=false` amb SQLSTATE `HY000`, lectures de participants i consulta de replay amb resultats falsos. El test restableix la flag local OFF en acabar.

**SUPERADA en la branca:** la interpretació silenciosa de fallada de consulta com a cessió inexistent. **NO SUPERAT:** validació de la taula real en InnoDB, concurrència, callbacks Redsys, end-to-end de pay/intranet/sif i qüestions fiscals de UC-016/020. El workflow GitHub només acreditarà tests si mostra passos executats; CI i proves reals són estats diferents.

**Límits:** cap merge, DDL, flag de hosting, FTP, SMTP, facturació ni desplegament. La prova tècnica només prova el guard i el seu contracte de classificació d'errors. [Dossier](../../04-casos-us/UC-020/2026-10-19-school-payer-takeover-pdo.md).
