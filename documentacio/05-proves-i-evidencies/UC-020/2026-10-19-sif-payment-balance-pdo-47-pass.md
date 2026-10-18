# UC-020 · Regressió nativa del saldo de matrícula SIF i font de pagaments

**Data:** 2026-10-19. **Main analitzat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Entorn de prova:** PHP 8.4.24 CLI, Linux, subclasses sintètiques de `PDO/PDOStatement` sense connexió i sense dades personals.

## Fonts executades (SHA byte-idèntics)

| Fitxer | Blob SHA |
| --- | --- |
| `sif/src/Service/RedsysCourseSifBalanceGuard.php` de `main` | `f30ed1e9f9297c769d6d9af4238e09d9536e5e77` |
| `sif/src/Service/RedsysCourseSifBalanceGuard.php` adaptat | `9e3084b629a39028b0c1eb5104bd69f19a894cc9` |
| `sif/tests/run-uc020-course-balance-pdo-offline.php` | `8574c9fcf0f9d5d2f5efbe86abaf642f2ca8a4a5` |
| `sif/src/Exception/SifException.php` (no modificat) | `666b776e462322f5112b52908a178e9a026cc979` |

```sh
php -l sif/src/Service/RedsysCourseSifBalanceGuard.php
php -l sif/tests/run-uc020-course-balance-pdo-offline.php
php sif/tests/run-uc020-course-balance-pdo-offline.php
```

| Versió real executada | PASS | FAIL | Exit |
| --- | ---: | ---: | ---: |
| Original de `main` | 18 | 29 | 1 |
| Correcció en branca | **47** | **0** | 0 |

**Cobertura:** cinc consultes amb errors `prepare/execute=false` i `PDOException`, `fetchAll=false` o excepció a les tres taules de ledger, `fetch=false`/excepció a la fila congelada, comprovació IDPAG + total, saldo inicial zero i 30€ confirmats, `paid_before`/opening, falta de conciliació de l'import llegat, parcial/reemborsament/reversió, origen pagador diferent, `FOR UPDATE`, imports i identificadors invàlids i transacció obligatòria. **47/47 PASS**. Sintaxi PHP dels dos fitxers **2/2 PASS**, SHA calculats localment amb `git hash-object` i contrastats amb blobs GitHub.

**No s'ha executat:** MySQL real, dues sessions, replays Redsys/HTTP/SMTP, PDF/QR/AEAT, E2E DEV/PRE, grants, DDL o desplegament. La prova no certifica el propietari del checkout (#1060) ni la idempotència fiscal completa.

**Diferència de contracte corregida:** `fetchAll=false` no és prova que el pagament no existeixi; la consulta ha de fallar tancada abans de crear una nova intenció. La fila de lock congela tant matrícula com IDPAG i total. No s'afegeix cap nova decisió comercial/fiscal. [Dossier de procedència](../../04-casos-us/UC-020/2026-10-19-sif-payment-ledger-pdo-failclosed.md).
