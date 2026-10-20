# UC-020 — Evidència del writer USOC en PDO silenciós i transaccions

**Data:** 20/10/2026. **PHP:** 8.4.24 CLI. **Entorn de test:** subclasses de `PDO`/`PDOStatement` sense connexió, sense secrets, dades de client o efectes fiscals.

| Fitxer executat | SHA Git exacte |
| --- | --- |
| `sif/src/Service/UsocSecretaryLegacyWriter.php` | `0aa9425ef9620ea679d814adf886f943f18aab47` |
| `sif/tests/run-uc020-usoc-writer-pdo-offline.php` | `73579bdce75b289fc12db0a7f99fd57f00a6acdf` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |

Els SHA s'han contrastat amb `git hash-object` del codi complet local. **Tots els tests realment executats sobre aquest writer:** **47 PASS / 0 FAIL, exit 0**. `php -l` de les tres fonts: PASS.

```sh
php -l sif/src/Exception/SifException.php
php -l sif/src/Service/UsocSecretaryLegacyWriter.php
php -l sif/tests/run-uc020-usoc-writer-pdo-offline.php
php sif/tests/run-uc020-usoc-writer-pdo-offline.php
```

**Matriu inclosa:** cua buida vàlida, 26 registres paginats a 25, cursor incorrecte, sis fallades PDO de `pending`, sis d'`inspect`, SQL i paràmetres, cinc estats d'error InnoDB, engine no transaccional, aprovació i replay sense nou UPDATE, `begin=false` o excepcional, `commit=false` o excepcional, commit indeterminat amb transacció ja tancada, quatre fallades d'UPDATE, 0/2/-1 files, `rowCount` excepcional, lectura posterior fallida, rollback fals/excepcional, denegació amb oferta controlada i denegació sense escriure davant error d'esquema/alta. **Els errors tècnics són 503; els conflictes reals es mantenen 409.**

La primera execució del runner va donar **44 PASS / 3 FAIL** per tres errors del **fixture**: SQLSTATE `null` normalitzat involuntàriament a `00000` i dos índexs de statement incorrectes. Es van corregir els dobles/asser­cions sense modificar el codi productiu; reexecució **47 PASS**. L'oferta USOC de producció **no està inclosa** al mateix test perquè el runner la substitueix per un doble; hi ha una suite separada per a `UsocSecretaryDenialOffer` real.

**No executat:** MySQL real, transaccions de dues connexions, SMTP, worker Redsys, expedient sensible, PDF/QR/AEAT, HTTP i DEV/PRE/PROD; el workflow de GitHub no es dona per PASS fins a inspeccionar els passos reals. Cap merge ni desplegament.
