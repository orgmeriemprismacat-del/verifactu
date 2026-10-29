-- WEB_DEV non-fiscal academic + group/pack integrity, SELECT ONLY.
-- Read both before and after data migration, preserve the same snapshot timestamp.
-- These are diagnostics, not constraints, and never create a fiscal invoice.
-- Every result is aggregate-only. Use separately in each selected snapshot;
-- no cross-server JOIN or inference of fiscal ownership is made here.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version;
SELECT 'inscripcions' AS table_name, COUNT(*) AS rows_count FROM inscripcions
UNION ALL SELECT 'curs',COUNT(*) FROM curs
UNION ALL SELECT 'cursos',COUNT(*) FROM cursos
UNION ALL SELECT 'packs',COUNT(*) FROM packs
UNION ALL SELECT 'info_pack',COUNT(*) FROM info_pack
UNION ALL SELECT 'respGrups',COUNT(*) FROM respGrups
UNION ALL SELECT 'preu',COUNT(*) FROM preu
UNION ALL SELECT 'descomptes',COUNT(*) FROM descomptes
UNION ALL SELECT 'descomptes_grup',COUNT(*) FROM descomptes_grup
UNION ALL SELECT 'recent_titulat',COUNT(*) FROM recent_titulat;
SELECT COUNT(*) AS invalid_enrollment_pk
 FROM inscripcions WHERE ID IS NULL OR ID<=0;
SELECT COUNT(*) AS shared_positive_idpag_groups,COALESCE(SUM(total_rows),0) AS member_rows
FROM (
  SELECT IDPAG,COUNT(*) AS total_rows FROM inscripcions
  WHERE IDPAG>0 GROUP BY IDPAG HAVING COUNT(*)>1
) AS shared;
-- Duplicate IDPAG for PACK/GRUP is expected; never UNIQUE(IDPAG).
SELECT COALESCE(SUM(IDPAG IS NULL),0) AS null_idpag_rows,
       COALESCE(SUM(IDPAG=0),0) AS legacy_zero_idpag_rows,
       COALESCE(SUM(IDPAG<0),0) AS negative_idpag_review_rows
FROM inscripcions;
-- Canonical PHP enrollment consumers join curs on ANY/MES/CURS.
SELECT COUNT(*) AS enrollments_without_canonical_curs_candidate
FROM inscripcions AS i WHERE NOT EXISTS (
  SELECT 1 FROM curs AS c
  WHERE c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
);
SELECT COUNT(*) AS enrollments_with_ambiguous_canonical_curs_candidate
FROM inscripcions AS i WHERE (
  SELECT COUNT(*) FROM curs AS c
  WHERE c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
)>1;
SELECT COUNT(*) AS repeated_canonical_curs_edition_values
FROM (SELECT ANY,MES,CURS FROM curs GROUP BY ANY,MES,CURS HAVING COUNT(*)>1) AS editions;
-- cursos is the preserved administrative/classroom model. It can have more
-- than one row per edition. Do not invent a cursos.id_Curs -> curs.ID_CURS FK.
SELECT COUNT(*) AS enrollments_without_legacy_cursos_candidate
FROM inscripcions AS i WHERE NOT EXISTS (
  SELECT 1 FROM cursos AS c
  WHERE c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
);
-- Existing historical exceptions remain review items; none authorizes repair.
-- Course identifiers are VARCHAR(15): compare their text, keeping letters and
-- leading zeroes. They are not numeric enrollment/payment identifiers.
SELECT COUNT(*) AS pack_members_without_catalog_course_candidate
FROM packs AS p WHERE NOT EXISTS
  (SELECT 1 FROM curs AS c WHERE c.ID_CURS=p.ID_CURS);
SELECT COUNT(*) AS pack_members_without_header_candidate
FROM packs AS p WHERE NOT EXISTS
  (SELECT 1 FROM info_pack AS h WHERE h.ID_PACK=p.ID_PACK);
SELECT COUNT(*) AS repeated_pack_component_pairs,
       COALESCE(SUM(total_rows-1),0) AS repeated_pack_component_extra_rows
FROM (
  SELECT ID_PACK,ID_CURS,COUNT(*) AS total_rows
  FROM packs GROUP BY ID_PACK,ID_CURS HAVING COUNT(*)>1
) AS components;
SELECT COUNT(*) AS group_contacts_without_enrollment_candidate
FROM respGrups AS g WHERE g.IDPAG>0 AND NOT EXISTS
  (SELECT 1 FROM inscripcions AS i WHERE i.IDPAG=g.IDPAG);
SELECT COUNT(*) AS repeated_positive_contact_idpag_values
FROM (SELECT IDPAG FROM respGrups WHERE IDPAG>0
      GROUP BY IDPAG HAVING COUNT(*)>1) AS contacts;
SELECT COUNT(*) AS historical_group_enrollments_without_contact
FROM inscripcions AS i WHERE i.TIPUS_INSC='G' AND NOT EXISTS
  (SELECT 1 FROM respGrups AS g WHERE g.IDPAG=i.IDPAG);
SELECT COUNT(*) AS historical_group_enrollments_with_ambiguous_contact
FROM inscripcions AS i WHERE i.TIPUS_INSC='G' AND
  (SELECT COUNT(*) FROM respGrups AS g WHERE g.IDPAG=i.IDPAG)>1;
SELECT 'curs' AS source_table,COUNT(*) AS price_candidate_absent_rows FROM curs AS s
 WHERE s.ID_PREU IS NOT NULL AND s.ID_PREU<>0 AND NOT EXISTS (SELECT 1 FROM preu AS p WHERE p.ID=s.ID_PREU)
UNION ALL SELECT 'cursos',COUNT(*) FROM cursos AS s
 WHERE s.ID_PREU IS NOT NULL AND s.ID_PREU<>0 AND NOT EXISTS (SELECT 1 FROM preu AS p WHERE p.ID=s.ID_PREU)
UNION ALL SELECT 'info_pack',COUNT(*) FROM info_pack AS s
 WHERE s.ID_PREU IS NOT NULL AND s.ID_PREU<>0 AND NOT EXISTS (SELECT 1 FROM preu AS p WHERE p.ID=s.ID_PREU)
UNION ALL SELECT 'descomptes',COUNT(*) FROM descomptes AS s
 WHERE s.ID_PREU IS NOT NULL AND s.ID_PREU<>0 AND NOT EXISTS (SELECT 1 FROM preu AS p WHERE p.ID=s.ID_PREU)
UNION ALL SELECT 'descomptes_grup',COUNT(*) FROM descomptes_grup AS s
 WHERE s.ID_PREU IS NOT NULL AND s.ID_PREU<>0 AND NOT EXISTS (SELECT 1 FROM preu AS p WHERE p.ID=s.ID_PREU);
SELECT COUNT(*) AS recent_titulat_without_enrollment_candidate
FROM recent_titulat AS r WHERE NOT EXISTS
  (SELECT 1 FROM inscripcions AS i WHERE i.ID=r.ID_INSC);
-- Zero dates are historical sentinels, not proof of a cancellation. CAST avoids
-- coercing a forbidden zero-date literal under strict SQL modes.
SELECT COUNT(*) AS cancellation_zero_date_sentinel_rows
FROM inscripcions WHERE CAST(DATA_BAIXA AS CHAR) IN ('0000-00-00','0000-00-00 00:00:00');
SELECT COUNT(*) AS cancellations_with_original_date,
       COALESCE(SUM(CASE WHEN MOTIU_BAIXA IS NULL OR TRIM(MOTIU_BAIXA)=''
                        THEN 1 ELSE 0 END),0)
         AS cancellation_reason_missing
FROM inscripcions WHERE DATA_BAIXA IS NOT NULL
  AND CAST(DATA_BAIXA AS CHAR) NOT IN ('','0000-00-00','0000-00-00 00:00:00');
SELECT COUNT(*) AS original_invoice_group_reference_rows
FROM inscripcions WHERE FACTURA_RELACIONADA IS NOT NULL
                      AND FACTURA_RELACIONADA>0;
-- This last count is only commercial lineage. Do not create WEB.fact_rels,
-- SIF.factura, CHARGE, REFUND, fiscal_queue or AEAT records from it.
