-- #2042 / #2030. DEV ONLY. Select web_dev manually, use SELECT-only account.
-- No gift codes, hashes, identities or enrollment IDs returned.
SELECT DATABASE() AS selected_schema;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('regal','inscripcions');
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
 AND ((TABLE_NAME = 'regal' AND COLUMN_NAME IN ('ID','CODI','IMPORT','USAT'))
 OR (TABLE_NAME = 'inscripcions' AND COLUMN_NAME IN
 ('ID','DNI','TIPUS_INSC','A_PAGAR','pag_observacions','OBSERVACIONS')))
 ORDER BY TABLE_NAME, ORDINAL_POSITION;
-- Counts only; no repair. Duplicate links are rejected even if only one is eligible.
SELECT COUNT(*) AS linked_enrollment_groups,
 COALESCE(SUM(link_count > 1),0) AS duplicate_link_groups,
 COALESCE(SUM(link_count = 1 AND eligible_count = 1),0) AS single_eligible_web_groups,
 COALESCE(SUM(link_count = 1 AND eligible_count = 0),0) AS single_ineligible_web_groups
 FROM (
 SELECT r.USAT, COUNT(*) AS link_count,
 SUM(CASE WHEN i.ID IS NOT NULL AND i.TIPUS_INSC IN ('I','R')
 AND i.A_PAGAR = 0 AND BINARY i.pag_observacions = BINARY r.CODI
 AND i.OBSERVACIONS LIKE '%CURS REGAL%' THEN 1 ELSE 0 END) AS eligible_count
 FROM regal r LEFT JOIN inscripcions i ON i.ID = r.USAT
 WHERE r.USAT > 0 GROUP BY r.USAT
 ) AS links
 WHERE DATABASE() = 'web_dev';
-- WEB eligibility alone never authorizes recovery.
