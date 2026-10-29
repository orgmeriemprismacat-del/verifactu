# Eines de migració WEB / GESTIO / SIF

## Lot V4 no fiscal — 29/10/2026

Per encàrrec explícit, el backfill UC-011 es resol en un xat separat.
**No executar V3 complet:** contenia quatre taules econòmiques legacy.
El ZIP V4 només prepara **84 SQL**: 68 dades core, 10 comercials,
5 dades d'accés i 1 conversió de motor sota revisió. Quatre taules
econòmiques excloses: `gestio_dev.factures`, `cobraments`,
`dates_cobraments`, `bestretes`; cap SQL de V4 escriu a SIF.

- **DDL WEB**: 26 SQL canònics (21 taules / 9 camps detectats
  absents al dump) fixats a
  `2026_10_29_nonfiscal_web_canonical_additive_manifest.json`;
  exportador `export_nonfiscal_web_additives_20261029.cjs`.
  Inspecció de només lectura:
  `2026_10_29_nonfiscal_web_schema_gaps_readonly.sql`.
- **DDL SIF**: 145 fitxers canònics, 87 sense entrada al ledger del
  dump, llista amb SHA de blob a
  `2026_10_29_sif_additive_schema_only_canonical_manifest.json`;
  cap facturació ni nou registre a AEAT.
- **Deltes no fiscals**: partició manifest
  `2026_10_29_nonfiscal_partition_manifest.json`; generador
  `build_nonfiscal_partition_20261029.py` a partir del V3 pinat.
  `@PRISMA_NONFISCAL_SCOPE_APPROVED` és obligatori i no s'autoestableix;
  riscos comercials i identitat necessiten aprovacions addicionals.
- **Proves**: 8 tests natius Python PASS sobre el paquet V4.
  No MySQL 8, concurrència, FTP, ni dades al hosting.

[Decisió](../../00-control/01-governanca/DEC-MIGRACIONS-NOFISCAL-V4-2026-10-29-02.md) ·
[Dossier de la implementació](../../documentacio/05-bases-de-dades/IMPLEMENTACIO-MIGRACIONS-ADDITIVES-DADES-NO-FISCALS-2026-10-29.md).


## ACTUALITZACIÓ 29/10/2026 — S'HA CORREGIT EL MAPA D'ORIGENS

**NO UTILITZAR** els 78 deltes del primer model com a paquet aplicable
al dump actual: combinaven fonts incorrectes, exigien InnoDB a l'origen
MyISAM, ometien `intra_dev` i no seguien les noves taules.

- Migració de dades: 63 WEB, 14 GESTIO, 11 INTRA; total 88 històriques.
  Les fonts reals són dos dumps **diferents**, `gestio (2).sql` i
  `intranet_prisma (3).sql`, a restaurar privadament i congelar.
- Generador de paquet revisat:
  `plan_verified_four_db_20261029.cjs` i
  `build_verified_four_db_package_20261029.cjs`;
  25 CSV `information_schema`, dos SHA-256 i bloqueig
  de MyISAM de destí i divergències de PK/camps.
- `gestio_dev.estat` és MyISAM; la conversió candidata és a
  `scripts/migration/review_only/` i **no s'ha executat**.
- `gestio_dev.factures.import` FLOAT→DECIMAL necessita prova
  monetària i aprovació individual.
- `apartats_` antic d'INTRANET té 91 registres i no es pot
  fusionar automàticament amb el menú actiu. Staging opcional.
- `calendari_moduls`, `model_calendaris` i `xerrades`
  són **exclusions de còpia**, mai ordres DROP.
- SIF: 145 migracions a main, 58 al ledger del dump, 87
  candidatures a inspecció física; no reproduir diners ni factures
  a partir del llegat.

[Runbook, estat i evidència](../../documentacio/05-bases-de-dades/IMPLEMENTACIO-MIGRACIO-QUATRE-BD-2026-10-29.md).
**DRAFT, cap DDL o INSERT aplicat al servidor.**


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
node --test scripts/migration/tests/snapshot_delta_planner.test.cjs
node --test scripts/migration/tests/snapshot_delta_fk_planner.test.cjs
node --test scripts/migration/tests/generate_snapshot_delta_sql.test.cjs
node --test scripts/migration/tests/generate_uc011_test_claim_replay.test.cjs
node --test scripts/migration/tests/prepare_uc011_reviewed_batches.test.cjs
node --test scripts/migration/tests/build_isolated_web_gestio_schema_package.test.cjs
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

## Reproducció real de dades del snapshot del 13/10

La còpia legacy CLI antiga només admet destinacions buides i
actualment no serveix per reprendre el dump sobre WEB_DEV/GESTIO_DEV
poblades. S'han afegit tres scripts amb funcions diferents:

- build_isolated_web_gestio_schema_package.cjs: 30 SQL ordenats
  per a esquema WEB/GESTIO NOU descartable, sense executar.
- 2026_10_28_snapshot_delta_metadata_readonly.sql:
  exporta 15 resultats metadata (columnes, índexs, taules, triggers i FK)
  per al generador diferencial.
- snapshot_delta_planner.cjs: compila SQL de només INSERT
  amb clau primària, comprovació exacta de fila existent i
  bloqueig de diferències; no genera nous UUID ni pagaments.
  Exigeix STRICT_ALL_TABLES, NO_AUTO_VALUE_ON_ZERO,
  foreign_key_checks=1 i unique_checks=1 a la sessió MySQL.
- generate_snapshot_delta_sql.cjs: pren 12 exportacions privades
  de metadata del snapshot source i de WEB/GESTIO, i prepara
  **78 fitxers SQL** de dades quan totes les estructures
  tenen PK, tipus compatibles, InnoDB i zero triggers.
  Els CSV porten TABLE_SCHEMA i es rebutgen els exports d'un
  esquema diferent de l'origen/destí seleccionat.
- snapshot_delta_fk_planner.cjs: valida els FK exportats,
  ordena els imports per dependències pare→fill i bloqueja
  referències externes, self-reference i cicles.
  L'ordre autoritzat és application_order del delta_manifest.json,
  no l'ordre alfabètic dels noms SQL.
  Manté fora del replay els dos outbox/enllaços WEB-SIF.
  També admet destins descartables web_test_rebuild_* i
  gestio_test_rebuild_* per a la prova de reconstrucció.
- prepare_uc011_reviewed_batches.cjs: transforma evidències
  individuals de factures històriques aprovades en lots
  de màxim 10 destinats a l'importador UC-011 canònic.
  No importa factures sense prova ni confon E_FACT amb
  emissió anterior al cobrament. Els JSON són **privats**.
- generate_uc011_test_claim_replay.cjs: adapta l'SQL
  existent de reparació d'identitats històriques a una
  base sif_test_rebuild_* aïllada, sense modificar
  l'SQL original ni crear registre AEAT.

**Procediment complet amb comandes i gates:**
documentacio/07-operacio-i-desplegaments/REPRODUCCIO-MIGRACIO-2026-10-13-WEB-SIF-2026-10-28.md.


## SQL preparat, no executat

- WEB: DDL additiu de clau única grup-document a fact_rels,
  després de comprovar els duplicats reals.
- SIF: backfill UC-011 només de claims històrics documentats 1:1.
- WEB: backfill monòton d'IDPAG considerant 14 fonts
  persistents, totes creades/validades abans de l'ús.
- Preflight/postflight: 9 fitxers SELECT-only per WEB, SIF,
  GESTIO, Redsys i les relacions transversals.

El hosting no disposa de SSH: els scripts de comprovació SQL
són compatibles amb phpMyAdmin, amb control d'esquema i permisos.
**No s'ha creat cap endpoint públic d'administració**.

Runbook complet, matrius, divergències i recuperació de DDL parcial:
documentacio/05-bases-de-dades/AUDITORIA-CONSOLIDACIO-MIGRACIONS-WEB-SIF-2026-10-28.md.

## Actualització 29/10/2026 — migració de les 4 BDs

**Les 78 taules del manifest del 13/10 NO cobreixen l'origen actual.**
No utilitzar el generador antic de 78 SQL per intentar completar
gestio (2).sql o INTRA. Les fonts actuals són gestio (2).sql i
intranet_prisma (3).sql, separades; els destins són WEB_DEV,
GESTIO_DEV i INTRA_DEV, i el SIF es tracta només via el seu
MigrationRunner i evidència fiscal. Les tres exclusions expressament
aprovades: calendari_moduls, model_calendaris i xerrades.

**Generador vigent basat en metadades físiques:**

- build_verified_four_db_package_20261029.cjs llegeix 25 CSV privats
  information_schema dels dos snapshots i dels tres destins.
- count_phpmyadmin_rows_20261029.cjs compta els 81 CREATE de GESTIO
  i els 14 CREATE d'INTRANET, inclosos els sense INSERT, sense llegir
  dades personals en memòria. Aborta davant formats no reconeguts.
- El generador compara SHA256 del dump abans/després del cens;
  plan_verified_four_db_20261029.cjs exigeix tots els comptatges.
  snapshot_delta_planner.cjs genera 88 scripts amb un guard
  COUNT(*)=recompte de la font, PK, control de conflictes, sessió
  estricta i aprovació explícita. La font ha de ser congelada i
  restaurada al mateix servidor SQL: una variable amb SHA no prova
  automàticament el contingut físic de la BD restaurada.
- Reconciliació preliminar dels dumps actuals:
  3.140 PK absents en 38 taules (294 WEB, 950 GESTIO, 1.896 INTRA);
  1.010 possibles divergències textuals entre files amb la mateixa
  PK en 20 taules. Cal comprovar-les a MySQL 8 (tipus, NULL i collation)
  abans de considerar-les conflictes reals.
- Diagnòstic d'INTRA en 2026_10_29_intra_role_sources_readonly.sql.
  El backfill de membres corregit és REVIEW ONLY i amb les dades
  actuals no autoritza cap permís. Els identificadors 10/11/12/72
  no consten al catàleg; el rol 0 té significat ambigu.
- Les 87 migracions SIF sense entrada al ledger del dump són
  candidats a conciliació física, NO 87 ALTER executables sense
  revisió. Vegeu el SQL read-only SIF de 29/10.

**Proves del codi nou:** 9 tests purs del planificador i 4 del
guard de rols PASS en un harness V8 amb mòduls simulats; cens real
dels dos dumps executat localment amb Node 22. Els 88 SQL del ZIP
conserven hashes verificats i 8 casos Python de referència;
dins el ZIP sense dumps privats: 7 PASS i 1 SKIP.
Cap prova de MySQL 8 ni cap escriptura a les BDs reals executada.

[Resultat detallat](../../documentacio/05-bases-de-dades/IMPLEMENTACIO-MIGRACIO-QUATRE-BD-2026-10-29.md) ·
[CSV agregat de divergències](../../documentacio/05-bases-de-dades/diagnostics/2026_10_29_reconciliacio_pk_i_valors_dumps_4bd.csv).

