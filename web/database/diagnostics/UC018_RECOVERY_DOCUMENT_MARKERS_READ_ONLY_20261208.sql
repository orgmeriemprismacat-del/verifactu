-- #2042 / #2110 / #2108. DEV ONLY. Select web_dev manually, SELECT-only account.
-- Supplemental to UC018_RECOVERY_READ_ONLY_20261128.sql (old reader baseline).
-- Stop before aggregates if schema/columns differ. No codes, identities, or enrollment IDs returned.
SELECT DATABASE() AS selected_schema;
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
 AND ((TABLE_NAME = 'regal' AND COLUMN_NAME IN ('ID','CODI','IMPORT','USAT'))
 OR (TABLE_NAME = 'inscripcions' AND COLUMN_NAME IN
 ('ID','DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','INSC CURS','TIPUS_INSC',
  'A_PAGAR','pag_observacions','OBSERVACIONS')))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Count every USAT link before assessing eligibility. Same eligibility
-- predicate as the typed candidate recovery reader, including legacy markers.
-- A classified row is NOT necessarily valid or attributable: SIF must check
-- exact frozen evidence, party, entitlement, destination, charge and allocation.
SELECT COUNT(*) AS linked_enrollment_groups,
 COALESCE(SUM(link_count > 1),0) AS duplicate_link_groups,
 COALESCE(SUM(link_count = 1 AND eligible_count = 1),0) AS single_eligible_web_groups,
 COALESCE(SUM(link_count = 1 AND old_eligible_count = 0 AND eligible_count = 1),0) AS newly_recognized_marker_groups,
 COALESCE(SUM(link_count = 1 AND eligible_count = 1 AND typed_count = 1),0) AS eligible_classification_present,
 COALESCE(SUM(link_count = 1 AND eligible_count = 1 AND unknown_count = 1),0) AS eligible_classification_unknown,
 COALESCE(SUM(link_count = 1 AND eligible_count = 1 AND partial_count = 1),0) AS eligible_classification_partial
FROM (
 SELECT r.USAT, COUNT(*) AS link_count,
 SUM(CASE WHEN i.ID IS NOT NULL AND i.TIPUS_INSC IN ('I','R')
   AND i.A_PAGAR = 0 AND BINARY i.pag_observacions = BINARY r.CODI
   AND i.OBSERVACIONS LIKE '%CURS REGAL%' THEN 1 ELSE 0 END) AS old_eligible_count,
 SUM(CASE WHEN i.ID IS NOT NULL AND i.TIPUS_INSC IN ('I','R')
   AND i.A_PAGAR = 0 AND BINARY i.pag_observacions = BINARY r.CODI
   AND (UPPER(COALESCE(i.`INSC CURS`, '')) = 'R'
      OR UPPER(COALESCE(i.TIPUS_INSC, '')) = 'R'
      OR UPPER(COALESCE(i.OBSERVACIONS, '')) LIKE '%CURS REGAL%')
   THEN 1 ELSE 0 END) AS eligible_count,
 SUM(CASE WHEN i.ID IS NOT NULL AND i.TIPUS_DOCUMENT IS NOT NULL
    AND i.PAIS_EMISSOR_DOCUMENT IS NOT NULL THEN 1 ELSE 0 END) AS typed_count,
 SUM(CASE WHEN i.ID IS NOT NULL AND i.TIPUS_DOCUMENT IS NULL
    AND i.PAIS_EMISSOR_DOCUMENT IS NULL THEN 1 ELSE 0 END) AS unknown_count,
 SUM(CASE WHEN i.ID IS NOT NULL AND ((i.TIPUS_DOCUMENT IS NULL AND i.PAIS_EMISSOR_DOCUMENT IS NOT NULL)
    OR (i.TIPUS_DOCUMENT IS NOT NULL AND i.PAIS_EMISSOR_DOCUMENT IS NULL)) THEN 1 ELSE 0 END) AS partial_count
 FROM regal r LEFT JOIN inscripcions i ON i.ID = r.USAT
 WHERE r.USAT > 0 GROUP BY r.USAT
) AS links
WHERE DATABASE() = 'web_dev';
-- No eligibility flag, backfill, identity inference, or authorization follows from these counts.
