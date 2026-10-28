# Eines de migració WEB / GESTIO / SIF

**Base fixada:** main ab65afea8a6fbf55f2415f5cb43deccd30980f7a.
**Lot:** PR #1405 (DRAFT). Cap migració aplicada al hosting.

## Eines disponibles en aquesta branca

- copy_web_production_to_development.php: script **CLI-only** de còpia
  revisada cap a WEB_DEV/GESTIO_DEV. NO escriu SIF i no s'ha executat.
- 2026_10_28_cross_schema_reconciliation_readonly.sql:
  SELECT-only, només si les tres BDs són accessibles al mateix servidor.
- build_model_schema_matrix.cjs: inventari de DDL/camps del model.
- compare_model_to_physical.cjs: diff local amb exports
  information_schema.COLUMNS de phpMyAdmin.
- compare_sif_migration_ledger.cjs: diff de nom/SHA-256 d'un
  CSV del ledger real SIF contra els fitxers SQL d'aquest checkout.
- build_dev_migration_order.cjs: ordre lexicogràfic per fitxer
  i avisos sobre SQL dinàmic, triggers i DML.
- check_2026_10_28_migration_safety.cjs: gates SQL estàtics.
- Tests node:test a scripts/migration/tests/.

**No està a main:** historical_replay.py i els tests de replay
del snapshot existeixen a la PR #1005 **draft/no fusionada**.
No són un migrador productiu, ni s'han incorporat a la PR #1405.
No donar per executable cap pas de replay fins a revisió expressa.

## Ordre de treball offline

Executar des d'un checkout Node.js del repositori, sense accés SQL:

~~~bash
node scripts/audit-web-pay-sif-migration-catalog.cjs --full
node scripts/migration/build_model_schema_matrix.cjs --output-dir=/private/reports/web-sif-20261028
node scripts/migration/build_dev_migration_order.cjs --baseline-sha=ab65afea8a6fbf55f2415f5cb43deccd30980f7a --output=/private/reports/web-sif-order.json
node --test scripts/migration/tests/build_model_schema_matrix.test.cjs
node --test scripts/migration/tests/compare_model_to_physical.test.cjs
node --test scripts/migration/tests/compare_sif_migration_ledger.test.cjs
node --test scripts/migration/tests/build_dev_migration_order.test.cjs
node scripts/migration/check_2026_10_28_migration_safety.cjs
~~~

El directori de reports ha d'estar fora del repositori i no
contenir credencials o dades personals versionades.

Primer exportar metadades i ledger SELECT-only a phpMyAdmin.
Per al ledger SIF, només quan la taula estigui confirmada:
~~~sql
SELECT MIGRATION_FILE,SHA256,APPLIED_AT
FROM sif_schema_migration ORDER BY MIGRATION_FILE;
~~~

Amb CSV privat separat per comes:
~~~bash
node scripts/migration/compare_sif_migration_ledger.cjs --schema=sif_dev --baseline-sha=ab65afea8a6fbf55f2415f5cb43deccd30980f7a --ledger=/private/export_sif_ledger.csv
~~~

**Missing ledger no significa missing DDL.** No s'ha de
registrar a mà ni reexecutar SQL antic sense comparació física.

## SQL preparat, no executat

- WEB: DDL additiu de clau única grup-document a fact_rels,
  després de comprovar els duplicats reals.
- SIF: backfill UC-011 només de claims històrics documentats 1:1.
- WEB: backfill monòton d'IDPAG considerant 14 fonts
  persistents, totes creades/validades abans de l'ús.
- Preflight/postflight: 8 fitxers SELECT-only per WEB, SIF,
  GESTIO, Redsys i les relacions transversals.

El hosting no disposa de SSH: els scripts de comprovació SQL
són compatibles amb phpMyAdmin, amb control d'esquema i permisos.
**No s'ha creat cap endpoint públic d'administració**.

Runbook complet, matrius, divergències i recuperació de DDL parcial:
documentacio/05-bases-de-dades/AUDITORIA-CONSOLIDACIO-MIGRACIONS-WEB-SIF-2026-10-28.md.
