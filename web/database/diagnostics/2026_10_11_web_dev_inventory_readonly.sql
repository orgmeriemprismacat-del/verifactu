-- WEB DEV / PrisMa: inventory 81-table target vs actual MySQL 8.0.40.
-- READ ONLY: metadata SELECT only; does not access or modify business rows.
-- DO NOT run the greenfield on a nonempty web_dev based on these counts.
USE `web_dev`;

-- 1. General state. Includes expected bridges and original excluded calendar.
SELECT DATABASE() AS selected_database, @@version AS mysql_version,
       COUNT(*) AS total_tables,
       COALESCE(SUM(TABLE_NAME='web_sif_integration_outbox'),0) AS outbox_exists,
       COALESCE(SUM(TABLE_NAME='web_sif_resource_link'),0) AS resource_link_exists,
       COALESCE(SUM(TABLE_NAME='calendari_moduls'),0) AS unused_calendari_moduls_exists,
       COALESCE(SUM(ENGINE<>'InnoDB'),0) AS non_innodb,
       COALESCE(SUM(TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0) AS non_utf8mb4
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='web_dev' AND TABLE_TYPE='BASE TABLE';

-- 2. Missing target tables: expected 81, based on main/web greenfield 2026-10-10.
WITH expected AS (
  SELECT name FROM JSON_TABLE(
    '["acredit_cdd","amigable","aobservacions","articles","aula","bestretes","calendaris","canonica","cobraments","codis_errors_web","collaboradors","contacte","contingut","curs","cursives","cursos","dates_cobraments","descomptes","descomptes_grup","estat","events","facts_rels","factures","faq","festius_dates","festius_text","filtres","gtafs_subv","head","honoraris","imatges","informacio","informe_tutor","info_pack","info_taller","inscripcions","inscripcions_reptes","intranet","jornades","keywords","mailing","mailing_centres","mailing_trobades","mesos","meta","model_calendaris","nivells","og","packs","pagina","params","perfils","perfils_list","personal","poblacions","poblacions_antic","poblacions_validar","preu","promocions","provincies","recent_titulat","regal","rel_cuho","reptes","reptes_enquestes","respGrups","revisio_tutor","sessions_sincrones","sinonims","slider","sortejos","suspesos","temes","textos","tramitsDep","trobades","twitter","vals","videos","web_sif_integration_outbox","web_sif_resource_link"]',
    '$[*]' COLUMNS(name VARCHAR(128) PATH '$')
  ) j
)
SELECT e.name AS missing_table
FROM expected e
LEFT JOIN information_schema.TABLES t
  ON t.TABLE_SCHEMA='web_dev' AND t.TABLE_TYPE='BASE TABLE'
 AND t.TABLE_NAME=e.name
WHERE t.TABLE_NAME IS NULL
ORDER BY e.name;

-- 3. Extra tables (never DROP based on this diagnostic).
WITH expected AS (
  SELECT name FROM JSON_TABLE(
    '["acredit_cdd","amigable","aobservacions","articles","aula","bestretes","calendaris","canonica","cobraments","codis_errors_web","collaboradors","contacte","contingut","curs","cursives","cursos","dates_cobraments","descomptes","descomptes_grup","estat","events","facts_rels","factures","faq","festius_dates","festius_text","filtres","gtafs_subv","head","honoraris","imatges","informacio","informe_tutor","info_pack","info_taller","inscripcions","inscripcions_reptes","intranet","jornades","keywords","mailing","mailing_centres","mailing_trobades","mesos","meta","model_calendaris","nivells","og","packs","pagina","params","perfils","perfils_list","personal","poblacions","poblacions_antic","poblacions_validar","preu","promocions","provincies","recent_titulat","regal","rel_cuho","reptes","reptes_enquestes","respGrups","revisio_tutor","sessions_sincrones","sinonims","slider","sortejos","suspesos","temes","textos","tramitsDep","trobades","twitter","vals","videos","web_sif_integration_outbox","web_sif_resource_link"]',
    '$[*]' COLUMNS(name VARCHAR(128) PATH '$')
  ) j
)
SELECT t.TABLE_NAME AS unexpected_table
FROM information_schema.TABLES t
LEFT JOIN expected e ON e.name=t.TABLE_NAME
WHERE t.TABLE_SCHEMA='web_dev' AND t.TABLE_TYPE='BASE TABLE'
  AND e.name IS NULL
ORDER BY t.TABLE_NAME;

-- 4. Original fiscal-related WEB schema and targeted type conversions.
-- The legacy WEB factures and facts_rels remain for compatibility.
-- SIF/pay remains the fiscal issuer/source of truth.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT,
       CHARACTER_SET_NAME, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='web_dev'
 AND (
      (TABLE_NAME='factures' AND COLUMN_NAME='import')
   OR (TABLE_NAME='inscripcions' AND COLUMN_NAME IN ('TELEFON','IDPAG','FACTURA_RELACIONADA','DATA_BAIXA'))
   OR (TABLE_NAME='contacte' AND COLUMN_NAME='CP')
   OR (TABLE_NAME='festius_dates' AND COLUMN_NAME='DATAF')
   OR (TABLE_NAME='web_sif_integration_outbox' AND COLUMN_NAME IN ('REQUEST_UUID','IDEMPOTENCY_KEY','STATUS','SNAPSHOT_SHA256'))
   OR (TABLE_NAME='web_sif_resource_link' AND COLUMN_NAME IN ('SOURCE_KIND','SOURCE_ID','SIF_RESOURCE_UUID'))
 )
ORDER BY TABLE_NAME,COLUMN_NAME;

-- 5. Missing named indexes from schema-next (17 performance + 6 SIF bridges).
WITH expected AS (
  SELECT name FROM JSON_TABLE(
    '["idx_insc_idpag","idx_insc_fact_rel","idx_insc_date","idx_insc_baixa","idx_fact_rel","idx_fact_order","idx_fact_series","idx_factrel_id","idx_factrel_group","idx_factrel_visible","idx_pack_course","idx_regal_fact_rel","idx_regal_code","idx_promo_code","idx_recent_insc","idx_desc_price_window","idx_info_pack_code","uq_web_sif_outbox_uuid","uq_web_sif_outbox_idempotency","idx_web_sif_outbox_queue","idx_web_sif_outbox_source","uq_web_sif_resource_link","idx_web_sif_resource_reverse"]',
    '$[*]' COLUMNS(name VARCHAR(128) PATH '$')
  ) j
)
SELECT e.name AS missing_index
FROM expected e
LEFT JOIN information_schema.STATISTICS s
  ON s.TABLE_SCHEMA='web_dev' AND s.INDEX_NAME=e.name
WHERE s.INDEX_NAME IS NULL
ORDER BY e.name;

-- 6. Actual indexes and keys on relevant WEB tables.
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ', ') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='web_dev'
AND TABLE_NAME IN
 ('inscripcions','factures','facts_rels','packs','regal',
  'promocions','recent_titulat','descomptes','info_pack',
  'web_sif_integration_outbox','web_sif_resource_link')
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;

-- Interpretation:
-- 81 tables with no missing/extra and the expected types/keys are a CANDIDATE,
-- NOT PASS until full postflight + real data/code integration tests.
-- Incomplete or unexpected schemas: STOP and prepare a targeted additive migration
-- after inspecting the full structure; never reimport a whole greenfield blindly.
