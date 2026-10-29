-- WEB_DEV non-fiscal academic + group/pack integrity, SELECT ONLY.
-- Read both before and after data migration, preserve the same snapshot timestamp.
-- These are diagnostics, not constraints, and never create a fiscal invoice.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version;
SELECT 'inscripcions' AS table_name, COUNT(*) AS rows_count FROM inscripcions
UNION ALL SELECT 'curs',COUNT(*) FROM curs
UNION ALL SELECT 'cursos',COUNT(*) FROM cursos
UNION ALL SELECT 'packs',COUNT(*) FROM packs
UNION ALL SELECT 'respGrups',COUNT(*) FROM respGrups
UNION ALL SELECT 'descomptes',COUNT(*) FROM descomptes
UNION ALL SELECT 'descomptes_grup',COUNT(*) FROM descomptes_grup;
SELECT COUNT(*) AS invalid_enrollment_pk
 FROM inscripcions WHERE ID IS NULL OR ID<=0;
SELECT COUNT(*) AS shared_positive_idpag_groups,COALESCE(SUM(total_rows),0) AS member_rows
FROM (
  SELECT IDPAG,COUNT(*) AS total_rows FROM inscripcions
  WHERE IDPAG>0 GROUP BY IDPAG HAVING COUNT(*)>1
) AS shared;
-- Duplicate IDPAG for PACK/GRUP is expected; never UNIQUE(IDPAG).
SELECT COUNT(*) AS enrollments_without_edition_candidate
FROM inscripcions AS i WHERE NOT EXISTS (
  SELECT 1 FROM cursos AS c
  WHERE c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
);
-- A candidate is not automatically an orphan: composite edition's id_Curs
-- may need separately reviewed commercial mapping.
SELECT COUNT(*) AS pack_members_without_catalog_course_candidate
FROM packs AS p WHERE NOT EXISTS
  (SELECT 1 FROM curs AS c WHERE c.ID_CURS=p.ID_CURS);
SELECT COUNT(*) AS group_contacts_without_enrollment_candidate
FROM respGrups AS g WHERE g.IDPAG>0 AND NOT EXISTS
  (SELECT 1 FROM inscripcions AS i WHERE i.IDPAG=g.IDPAG);
SELECT COUNT(*) AS cancellations_with_original_reason,
       SUM(CASE WHEN DATA_BAIXA IS NOT NULL AND
                     (MOTIU_BAIXA IS NULL OR TRIM(MOTIU_BAIXA)='') THEN 1 ELSE 0 END)
         AS cancellation_reason_missing
FROM inscripcions WHERE DATA_BAIXA IS NOT NULL;
SELECT COUNT(*) AS original_invoice_group_reference_rows
FROM inscripcions WHERE FACTURA_RELACIONADA IS NOT NULL
                      AND FACTURA_RELACIONADA>0;
-- This last count is only commercial lineage. Do not create WEB.fact_rels,
-- SIF.factura, CHARGE, REFUND, fiscal_queue or AEAT records from it.
