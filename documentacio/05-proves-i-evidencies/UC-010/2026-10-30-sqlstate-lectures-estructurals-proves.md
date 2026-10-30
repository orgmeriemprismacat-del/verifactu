# UC-010 — Qualificació de SQLSTATE en dues lectures estructurals

**Data:** 30/10/2026 · **Owner:** PR #1410 · **Consumer en integració:** UC-011, PR #1432.

## Correcció de codi aplicada

Els lectors `Uc010MigrationSafetyGuard::firstBlockRows()` i `Uc010GovernancePrefixRecoveryGuard::rows()` ara exigeixen `PDOStatement::errorCode() === '00000'` **després de `fetchAll(PDO::FETCH_ASSOC)`**. Això impedeix considerar metadades vàlides les files aparentment correctes quan el controlador ha registrat un error silenciós.

No s'ha creat cap classe paral·lela de permisos ni de migracions, no s'ha alterat el `MigrationRunner`, cap DDL de UC-011, la seqüència fiscal ni el ledger.

**Blobs de classe auditats:** primer bloc `7a41ca40ca530dd42641973dd89783066a389e4b`, governança `bb9acf74a4e9d36a0f9ccd54ce2b08980e201fc8`.

## Proves i límits

S'ha afegit una suite **que utilitza les classes completes mitjançant ReflectionMethod**: `sif/tests/run-uc010-structural-row-sqlstate-no-db.php`, Git blob `be57d50cab532165f9314d6d5c730236be5bfc5a`. Conté 16 casos definits: estat correcte i set fallades de lectura per cadascun dels dos mètodes, amb PDO simulat i prohibició de DDL/DML.

La suite completa sobre el checkout real està **PENDENT d'execució**. S'ha executat localment una reproducció dels **dos cossos de mètode**, contrastats amb el codi GitHub sense diferències de format (fingerprints FNV-1a `27e86c04` i `f8179e3e`), amb **16/16 PASS**. No confondre aquesta reproducció amb la suite oficial.

Com a prova de no regressió del consumidor UC-011, s'han reexecutat les cinc suites locals PHP de preflight, lectures silencioses, recuperació i visibilitat triggers: **207/207 PASS**, separades dels 16 casos anteriors.

**Pendent i bloquejant:** executar les tres suites estructurals completes UC-010 afectades, la nova regressió reflectida, i MySQL8 aïllat amb fonts i destinació verificats. Mantenir DRAFT/NO-GO; no autoritzar DDL sobre DEV/PROD.

[Traçabilitat completa al dossier UC-011 46](https://github.com/orgmeriemprismacat-del/verifactu/blob/c143d07586f2b8a3ee6d124ba0cd1e3623356db6/documentacio/04-casos-us/UC-011/46-lectures-uc010-sqlstate-i-composicio-c26-2026-10-30.md). Cap dada personal, secret, factura o canvi de registre fiscal publicat.
