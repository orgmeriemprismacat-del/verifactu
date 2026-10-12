-- WEB DOMAIN SPLIT CANDIDATE postflight / read-only MySQL 8.
-- ONLY after approved import of 66-table WEB schema; NEVER test 81-table compatibility
-- against this gate. Choose web_dev or web_pre in phpMyAdmin first.
-- Does not query, change or delete business data.
SELECT DATABASE() AS db_name, @@version AS mysql_version,
 CASE WHEN DATABASE() IN ('web_dev','web_pre') THEN 'EXPECTED_DB'
      ELSE 'STOP_WRONG_DB' END AS db_gate;

SELECT COUNT(*) AS actual_tables, 66 AS expected_tables,
 COALESCE(SUM(ENGINE='InnoDB'),0) AS innodb_tables,
 COALESCE(SUM(ENGINE<>'InnoDB'),0) AS incompatible_engine_tables,
 COALESCE(SUM(TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0) AS incompatible_collation_tables,
 COALESCE(SUM(TABLE_NAME='web_sif_integration_outbox'),0) AS outbox_present,
 COALESCE(SUM(TABLE_NAME='web_sif_resource_link'),0) AS resource_link_present
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE';

-- Missing one of the 66 expected.
WITH expected AS (
 SELECT name FROM JSON_TABLE(
   '["acredit_cdd","amigable","articles","aula","canonica","codis_errors_web","collaboradors","contacte","contingut","curs","cursives","cursos","descomptes","descomptes_grup","events","faq","festius_dates","festius_text","filtres","gtafs_subv","head","honoraris","imatges","informacio","info_pack","info_taller","inscripcions","inscripcions_reptes","jornades","keywords","mailing","meta","nivells","og","packs","pagina","params","perfils","perfils_list","personal","poblacions","poblacions_antic","poblacions_validar","preu","promocions","provincies","recent_titulat","regal","rel_cuho","reptes","reptes_enquestes","respGrups","sessions_sincrones","sinonims","slider","sortejos","temes","textos","tramitsDep","trobades","twitter","vals","videos","web_sif_integration_outbox","fact_rels","web_sif_resource_link"]', '$[*]' COLUMNS(name VARCHAR(128) PATH '$')
 ) AS j
)
SELECT e.name AS missing_table FROM expected e
LEFT JOIN information_schema.TABLES t
 ON t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=e.name AND t.TABLE_TYPE='BASE TABLE'
WHERE t.TABLE_NAME IS NULL ORDER BY e.name;

-- Unexpected existing table (STOP and assess; never auto-DROP).
WITH expected AS (
 SELECT name FROM JSON_TABLE(
   '["acredit_cdd","amigable","articles","aula","canonica","codis_errors_web","collaboradors","contacte","contingut","curs","cursives","cursos","descomptes","descomptes_grup","events","faq","festius_dates","festius_text","filtres","gtafs_subv","head","honoraris","imatges","informacio","info_pack","info_taller","inscripcions","inscripcions_reptes","jornades","keywords","mailing","meta","nivells","og","packs","pagina","params","perfils","perfils_list","personal","poblacions","poblacions_antic","poblacions_validar","preu","promocions","provincies","recent_titulat","regal","rel_cuho","reptes","reptes_enquestes","respGrups","sessions_sincrones","sinonims","slider","sortejos","temes","textos","tramitsDep","trobades","twitter","vals","videos","web_sif_integration_outbox","fact_rels","web_sif_resource_link"]', '$[*]' COLUMNS(name VARCHAR(128) PATH '$')
 ) AS j
)
SELECT t.TABLE_NAME AS unexpected_table FROM information_schema.TABLES t
LEFT JOIN expected e ON e.name=t.TABLE_NAME
WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_TYPE='BASE TABLE'
 AND e.name IS NULL ORDER BY t.TABLE_NAME;

-- Confirm that old invoice tables were not created alongside the SIF bridge.
SELECT TABLE_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'
 AND TABLE_NAME IN ('factures','facts_rels',
   'aobservacions','bestretes','calendaris','calendari_moduls','estat','model_calendaris',
   'cobraments','dates_cobraments','informe_tutor','intranet',
   'mailing_centres','mailing_trobades','mesos',
   'revisio_tutor','suspesos')
ORDER BY TABLE_NAME;

-- Business reference fields continue to exist locally while
-- SIF fact_rels resolves to UUID_FACTURA over authenticated API.
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
 AND COLUMN_NAME IN ('ID','IDPAG','FACTURA_RELACIONADA','A_PAGAR','PAGAMENT')
ORDER BY COLUMN_NAME;

-- WEB mailing stays local for enrollment and opt-in, with migration of existing
-- newsletter subscription/withdrawal state from gestio at controlled cutover.
SELECT TABLE_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mailing' AND TABLE_TYPE='BASE TABLE';

-- WEB joins by FACTURA_RELACIONADA to ALL inscriptions in its legacy group.
-- Source-specific allocation/line attribution is canonical at SIF and NOT
-- encoded in the WEB bridge. A NULL legacy group cannot be matched here.
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fact_rels'
ORDER BY ORDINAL_POSITION;

-- PASS: zero rows. Internal correction fields must not exist in WEB bridge.
SELECT COLUMN_NAME AS unexpected_bridge_column
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fact_rels'
  AND COLUMN_NAME IN ('SUPERSEDES_ID','CORRECTION_REASON','ACTOR_ID');

-- Expect exactly three CHECKs, no self-reference FK, and indexes for group and UUID.
SELECT tc.CONSTRAINT_NAME,tc.CONSTRAINT_TYPE,
       cc.CHECK_CLAUSE
FROM information_schema.TABLE_CONSTRAINTS AS tc
LEFT JOIN information_schema.CHECK_CONSTRAINTS AS cc
  ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA
 AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME
WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME='fact_rels'
ORDER BY tc.CONSTRAINT_TYPE,tc.CONSTRAINT_NAME;

-- A group can correspond to MULTIPLE invoices, and an invoice can be used
-- across different groups only after reconciliation with the SIF.
-- Duplicate rows for the same group + UUID require manual audit/reconciliation.
-- Correction history belongs to a separate immutable audit trail.
SELECT FACTURA_RELACIONADA,SIF_UUID_FACTURA,COUNT(*) AS related_rows
FROM fact_rels
GROUP BY FACTURA_RELACIONADA,SIF_UUID_FACTURA
HAVING COUNT(*)>1
ORDER BY related_rows DESC,FACTURA_RELACIONADA;

-- Diagnostic group coverage; no data is mutated. A registered group without
-- inscriptions might be an orphan, or the enrollment migration is unfinished.
SELECT fr.FACTURA_RELACIONADA,COUNT(*) AS related_rows
FROM fact_rels fr
LEFT JOIN inscripcions i
 ON i.FACTURA_RELACIONADA=fr.FACTURA_RELACIONADA
WHERE i.ID IS NULL
GROUP BY fr.FACTURA_RELACIONADA
ORDER BY fr.FACTURA_RELACIONADA;

-- Multi-inscription group is EXPECTED, not an error.
SELECT FACTURA_RELACIONADA,COUNT(*) AS inscriptions_in_group
FROM inscripcions
WHERE FACTURA_RELACIONADA IS NOT NULL
GROUP BY FACTURA_RELACIONADA
HAVING COUNT(*)>1
ORDER BY inscriptions_in_group DESC
LIMIT 20;

-- Potentially reused group numbers across academic years or entities:
-- audit these results before making a group-only bridge live. A repeated
-- grouping across courses is not itself an error, but ambiguity is risky.
SELECT FACTURA_RELACIONADA,
       COUNT(*) AS inscriptions,
       COUNT(DISTINCT `ANY`) AS distinct_academic_years,
       COUNT(DISTINCT ENTITAT) AS distinct_entities
FROM inscripcions
WHERE FACTURA_RELACIONADA IS NOT NULL
GROUP BY FACTURA_RELACIONADA
HAVING COUNT(DISTINCT `ANY`) > 1
    OR COUNT(DISTINCT ENTITAT) > 1
ORDER BY inscriptions DESC
LIMIT 100;

SELECT COUNT(*) AS zero_invoice_groups_in_inscriptions
FROM inscripcions
WHERE FACTURA_RELACIONADA=0;

-- Indexes that support the SIF outbox and UUID links.
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,
 GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('web_sif_integration_outbox','web_sif_resource_link')
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;

-- This confirms only DDL. It does NOT certify PHP/JS, real SIF endpoints,
-- mailing historical cutover/sync, historical invoice reads, or IDPAG allocator.
)
 ) AS j
)
SELECT e.name AS missing_table FROM expected e
LEFT JOIN information_schema.TABLES t
 ON t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=e.name AND t.TABLE_TYPE='BASE TABLE'
WHERE t.TABLE_NAME IS NULL ORDER BY e.name;

-- Unexpected existing table (STOP and assess; never auto-DROP).
WITH expected AS (
 SELECT name FROM JSON_TABLE(
   '["acredit_cdd","amigable","articles","aula","canonica","codis_errors_web","collaboradors","contacte","contingut","curs","cursives","cursos","descomptes","descomptes_grup","events","faq","festius_dates","festius_text","filtres","gtafs_subv","head","honoraris","imatges","informacio","info_pack","info_taller","inscripcions","inscripcions_reptes","jornades","keywords","mailing","meta","nivells","og","packs","pagina","params","perfils","perfils_list","personal","poblacions","poblacions_antic","poblacions_validar","preu","promocions","provincies","recent_titulat","regal","rel_cuho","reptes","reptes_enquestes","respGrups","sessions_sincrones","sinonims","slider","sortejos","temes","textos","tramitsDep","trobades","twitter","vals","videos","web_sif_integration_outbox","fact_rels","web_sif_resource_link"]', '$[*]' COLUMNS(name VARCHAR(128) PATH '$')
 ) AS j
)
SELECT t.TABLE_NAME AS unexpected_table FROM information_schema.TABLES t
LEFT JOIN expected e ON e.name=t.TABLE_NAME
WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_TYPE='BASE TABLE'
 AND e.name IS NULL ORDER BY t.TABLE_NAME;

-- Confirm that old invoice tables were not created alongside the SIF bridge.
SELECT TABLE_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'
 AND TABLE_NAME IN ('factures','facts_rels',
   'aobservacions','bestretes','calendaris','calendari_moduls','estat','model_calendaris',
   'cobraments','dates_cobraments','informe_tutor','intranet',
   'mailing_centres','mailing_trobades','mesos',
   'revisio_tutor','suspesos')
ORDER BY TABLE_NAME;

-- Business reference fields continue to exist locally while
-- SIF fact_rels resolves to UUID_FACTURA over authenticated API.
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
 AND COLUMN_NAME IN ('ID','IDPAG','FACTURA_RELACIONADA','A_PAGAR','PAGAMENT')
ORDER BY COLUMN_NAME;

-- WEB mailing stays local for enrollment and opt-in, with migration of existing
-- newsletter subscription/withdrawal state from gestio at controlled cutover.
SELECT TABLE_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mailing' AND TABLE_TYPE='BASE TABLE';

-- WEB joins by FACTURA_RELACIONADA to ALL inscriptions in its legacy group.
-- Source-specific allocation/line attribution is canonical at SIF and NOT
-- encoded in the WEB bridge. A NULL legacy group cannot be matched here.
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fact_rels'
ORDER BY ORDINAL_POSITION;

-- PASS: zero rows. Internal correction fields must not exist in WEB bridge.
SELECT COLUMN_NAME AS unexpected_bridge_column
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fact_rels'
  AND COLUMN_NAME IN ('SUPERSEDES_ID','CORRECTION_REASON','ACTOR_ID');

-- Expect exactly three CHECKs, no self-reference FK, and indexes for group and UUID.
SELECT tc.CONSTRAINT_NAME,tc.CONSTRAINT_TYPE,
       cc.CHECK_CLAUSE
FROM information_schema.TABLE_CONSTRAINTS AS tc
LEFT JOIN information_schema.CHECK_CONSTRAINTS AS cc
  ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA
 AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME
WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME='fact_rels'
ORDER BY tc.CONSTRAINT_TYPE,tc.CONSTRAINT_NAME;

-- A group can correspond to MULTIPLE invoices, and an invoice can be used
-- across different groups only after reconciliation with the SIF.
-- Duplicate rows for the same group + UUID require manual audit/reconciliation.
-- Correction history belongs to a separate immutable audit trail.
SELECT FACTURA_RELACIONADA,SIF_UUID_FACTURA,COUNT(*) AS related_rows
FROM fact_rels
GROUP BY FACTURA_RELACIONADA,SIF_UUID_FACTURA
HAVING COUNT(*)>1
ORDER BY related_rows DESC,FACTURA_RELACIONADA;

-- Diagnostic group coverage; no data is mutated. A registered group without
-- inscriptions might be an orphan, or the enrollment migration is unfinished.
SELECT fr.FACTURA_RELACIONADA,COUNT(*) AS related_rows
FROM fact_rels fr
LEFT JOIN inscripcions i
 ON i.FACTURA_RELACIONADA=fr.FACTURA_RELACIONADA
WHERE i.ID IS NULL
GROUP BY fr.FACTURA_RELACIONADA
ORDER BY fr.FACTURA_RELACIONADA;

-- Multi-inscription group is EXPECTED, not an error.
SELECT FACTURA_RELACIONADA,COUNT(*) AS inscriptions_in_group
FROM inscripcions
WHERE FACTURA_RELACIONADA IS NOT NULL
GROUP BY FACTURA_RELACIONADA
HAVING COUNT(*)>1
ORDER BY inscriptions_in_group DESC
LIMIT 20;

-- Potentially reused group numbers across academic years or entities:
-- audit these results before making a group-only bridge live. A repeated
-- grouping across courses is not itself an error, but ambiguity is risky.
SELECT FACTURA_RELACIONADA,
       COUNT(*) AS inscriptions,
       COUNT(DISTINCT `ANY`) AS distinct_academic_years,
       COUNT(DISTINCT ENTITAT) AS distinct_entities
FROM inscripcions
WHERE FACTURA_RELACIONADA IS NOT NULL
GROUP BY FACTURA_RELACIONADA
HAVING COUNT(DISTINCT `ANY`) > 1
    OR COUNT(DISTINCT ENTITAT) > 1
ORDER BY inscriptions DESC
LIMIT 100;

SELECT COUNT(*) AS zero_invoice_groups_in_inscriptions
FROM inscripcions
WHERE FACTURA_RELACIONADA=0;

-- Indexes that support the SIF outbox and UUID links.
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,
 GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('web_sif_integration_outbox','web_sif_resource_link')
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;

-- This confirms only DDL. It does NOT certify PHP/JS, real SIF endpoints,
-- mailing historical cutover/sync, historical invoice reads, or IDPAG allocator.
)
 ) AS j
)
SELECT t.TABLE_NAME AS unexpected_table FROM information_schema.TABLES t
LEFT JOIN expected e ON e.name=t.TABLE_NAME
WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_TYPE='BASE TABLE'
 AND e.name IS NULL ORDER BY t.TABLE_NAME;

-- Confirm that old invoice tables were not created alongside the SIF bridge.
SELECT TABLE_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'
 AND TABLE_NAME IN ('factures','facts_rels',
   'aobservacions','bestretes','calendaris','calendari_moduls','estat','model_calendaris',
   'cobraments','dates_cobraments','informe_tutor','intranet',
   'mailing_centres','mailing_trobades','mesos',
   'revisio_tutor','suspesos')
ORDER BY TABLE_NAME;

-- Business reference fields continue to exist locally while
-- SIF fact_rels resolves to UUID_FACTURA over authenticated API.
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
 AND COLUMN_NAME IN ('ID','IDPAG','FACTURA_RELACIONADA','A_PAGAR','PAGAMENT')
ORDER BY COLUMN_NAME;

-- WEB mailing stays local for enrollment and opt-in, with migration of existing
-- newsletter subscription/withdrawal state from gestio at controlled cutover.
SELECT TABLE_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mailing' AND TABLE_TYPE='BASE TABLE';

-- WEB joins by FACTURA_RELACIONADA to ALL inscriptions in its legacy group.
-- Source-specific allocation/line attribution is canonical at SIF and NOT
-- encoded in the WEB bridge. A NULL legacy group cannot be matched here.
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fact_rels'
ORDER BY ORDINAL_POSITION;

-- PASS: zero rows. Internal correction fields must not exist in WEB bridge.
SELECT COLUMN_NAME AS unexpected_bridge_column
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fact_rels'
  AND COLUMN_NAME IN ('SUPERSEDES_ID','CORRECTION_REASON','ACTOR_ID');

-- Expect exactly three CHECKs, no self-reference FK, and indexes for group and UUID.
SELECT tc.CONSTRAINT_NAME,tc.CONSTRAINT_TYPE,
       cc.CHECK_CLAUSE
FROM information_schema.TABLE_CONSTRAINTS AS tc
LEFT JOIN information_schema.CHECK_CONSTRAINTS AS cc
  ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA
 AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME
WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME='fact_rels'
ORDER BY tc.CONSTRAINT_TYPE,tc.CONSTRAINT_NAME;

-- A group can correspond to MULTIPLE invoices, and an invoice can be used
-- across different groups only after reconciliation with the SIF.
-- Duplicate rows for the same group + UUID require manual audit/reconciliation.
-- Correction history belongs to a separate immutable audit trail.
SELECT FACTURA_RELACIONADA,SIF_UUID_FACTURA,COUNT(*) AS related_rows
FROM fact_rels
GROUP BY FACTURA_RELACIONADA,SIF_UUID_FACTURA
HAVING COUNT(*)>1
ORDER BY related_rows DESC,FACTURA_RELACIONADA;

-- Diagnostic group coverage; no data is mutated. A registered group without
-- inscriptions might be an orphan, or the enrollment migration is unfinished.
SELECT fr.FACTURA_RELACIONADA,COUNT(*) AS related_rows
FROM fact_rels fr
LEFT JOIN inscripcions i
 ON i.FACTURA_RELACIONADA=fr.FACTURA_RELACIONADA
WHERE i.ID IS NULL
GROUP BY fr.FACTURA_RELACIONADA
ORDER BY fr.FACTURA_RELACIONADA;

-- Multi-inscription group is EXPECTED, not an error.
SELECT FACTURA_RELACIONADA,COUNT(*) AS inscriptions_in_group
FROM inscripcions
WHERE FACTURA_RELACIONADA IS NOT NULL
GROUP BY FACTURA_RELACIONADA
HAVING COUNT(*)>1
ORDER BY inscriptions_in_group DESC
LIMIT 20;

-- Potentially reused group numbers across academic years or entities:
-- audit these results before making a group-only bridge live. A repeated
-- grouping across courses is not itself an error, but ambiguity is risky.
SELECT FACTURA_RELACIONADA,
       COUNT(*) AS inscriptions,
       COUNT(DISTINCT `ANY`) AS distinct_academic_years,
       COUNT(DISTINCT ENTITAT) AS distinct_entities
FROM inscripcions
WHERE FACTURA_RELACIONADA IS NOT NULL
GROUP BY FACTURA_RELACIONADA
HAVING COUNT(DISTINCT `ANY`) > 1
    OR COUNT(DISTINCT ENTITAT) > 1
ORDER BY inscriptions DESC
LIMIT 100;

SELECT COUNT(*) AS zero_invoice_groups_in_inscriptions
FROM inscripcions
WHERE FACTURA_RELACIONADA=0;

-- Indexes that support the SIF outbox and UUID links.
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,
 GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('web_sif_integration_outbox','web_sif_resource_link')
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;

-- This confirms only DDL. It does NOT certify PHP/JS, real SIF endpoints,
-- mailing historical cutover/sync, historical invoice reads, or IDPAG allocator.
