# UC-074 · Evidència local de capacitat de test del servei · 25/10/2026

**Repositori:** `orgmeriemprismacat-del/verifactu`. **PR:** #1316, no merged.

## Blobs byte-idèntics, comprovats amb git hash-object

- `FiscalRecordLegacyCliWriteGate.php`: `5bb174394d48e646ddf42e5cf4828fbe3d29d385`.
- `FiscalRecordLegacyTestAuthorization.php`: `c4f057fc581a1083da45a931ae46d39d442d3e94`.
- `SifException.php`: `666b776e462322f5112b52908a178e9a026cc979`.

PHP CLI 8.4.24: `php -l` PASS per les classes exactes; harness local d'obtenció de capacitat en `SIF_ENV=test` 5/5 PASS (test permès, BD productiva o host remot denegats). Un procés que **no** era de test no ha pogut obtenir capacitat amb l'etiqueta `'test'`: HTTP 403, PASS.

PHP CLI 8.4.24, classe exacta, PDO/PDOStatement simulats **sense DB**: 7/7 PASS en `assertConnection()`. Rebutja la connexió quan `SELECT DATABASE()` és `factures`, `sif_dev`, `sif_test-bad` o cadena buida, i quan el procés canvia a `production`. Accepta `sif_test` i `sif_test_uc074`.

El runner pur `sif/tests/run-uc074-service-legacy-pdo-no-db.php` i el de servei default-deny són proves versionades, però **NO EXECUTADES amb el bootstrap íntegre**. Igualment NO EXECUTAT: lint/integració completa de `FiscalRecordService.php` contra checkout, `TestDatabase::fresh`, CLI MySQL, HTTP, AEAT, concurrència i hosting. El PASS local **no equival** a un GO del SIF.

Tots els flags i dades d'entorn queden intactes.
