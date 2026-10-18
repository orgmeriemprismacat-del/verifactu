# UC-020 — prova nativa del mutex de cobrament per matrícula

**Revisió:** 2026-10-19 · `main@2e896a69ed75921cf65d157b1264f8590341eec5` · PR #1162 DRAFT.

**Comanda:** `php sif/tests/run-uc020-enrollment-payment-lock-pdo-offline.php`. Fonts byte-a-byte verificades amb `git hash-object`, igual al blob GitHub publicat:

| Fitxer | Blob exacte |
| --- | --- |
| `sif/src/Repository/EnrollmentPaymentFlowLockRepository.php` (abans) | `f32d4647c90c19405ee48b23640cee689ec396ff` |
| `sif/src/Repository/EnrollmentPaymentFlowLockRepository.php` (corregit) | `dffc0783e25a5ee4993df2a598a2cb2f2e89639c` |
| `sif/tests/run-uc020-enrollment-payment-lock-pdo-offline.php` | `00a621a625abcbb96d28a353a7509b6df433a0af` |
| `sif/src/Exception/SifException.php` (sense canvi) | `666b776e462322f5112b52908a178e9a026cc979` |

La prova fa servir instàncies de subclasses de `PDO` i `PDOStatement` que no obren cap connexió. Les 30 comprovacions cobreixen: transacció obligatòria; origen 0/negatiu; INSERT IGNORE i SELECT FOR UPDATE reeixits; resultat `PDO::fetchColumn` com a `int` o `string`; `prepare/execute=false`; `PDOException` en preparació/exe­cució/lectura; manca de fila de lock amb SQLSTATE `00000`, `02000` o `HY000`; ID incorrecte/nul; deduplicació i ordre dels locks per diverses matrícules; relacions que no són `INSCRIPCIO/ORIGIN`; decimal fora de rang (sense saturació a `PHP_INT_MAX`).

| Versió executada | PASS | FAIL | Exit |
| --- | ---: | ---: | ---: |
| Font de main anterior | 11 | 19 | 1 |
| Font corregida | **30** | **0** | 0 |

`php -l` tant del repositori com del test: **PASS**. PHP 8.4.24 (CLI, Linux); sense secrets, SQL real, MySQL, HTTP, SOAP, Redsys, SMTP, PDF ni AEAT.

**Límit:** la prova comprova els resultats del repositori i l'aturada davant retorns tècnics, però no demostra locks reals entre processos MySQL ni el rollback conjunt del checkout; això queda per a la validació final d'entorns i el front propietari #1060. GitHub Actions s'ha de valorar pel nou HEAD després de publicar; no assumir CI verd.

**Acord existent:** fail-closed i idempotència del SIF, SQL i l'ordre de locks existents mantinguts. Cap decisió comercial o fiscal nova. Sense merge, DDL, desplegament ni flags.
