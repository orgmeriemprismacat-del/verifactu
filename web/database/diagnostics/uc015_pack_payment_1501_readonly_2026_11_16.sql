-- UC015 PAY-DEV PACK / 1501: read-only checks of the WEB enrollment edition.
-- Run in phpMyAdmin with WEB-DEV selected; do NOT execute in SIF or PROD.
-- Set @pack_diagnostic_idpag locally to the relevant positive IDPAG; do not
-- share the value, HTTP bearer, tokens, names, DNI, email or OBSERVACIONS.
-- All SQL SELECTs are explicitly scoped to web_dev. SET changes only a local
-- MySQL session variable; it does not update a persistent table.
SET @pack_diagnostic_idpag := 0;

-- 1. There must be active PACK members and consistent basic metadata.
-- We only print counts, no records or identifier.
SELECT
  COUNT(*) AS active_pack_enrollments,
  COALESCE(SUM(CASE WHEN INSTR(COALESCE(OBSERVACIONS, ''), 'PACK|') > 0
                    THEN 1 ELSE 0 END), 0) AS members_with_pack_marker,
  COALESCE(SUM(CASE WHEN A_PAGAR IS NULL THEN 1 ELSE 0 END), 0) AS members_without_due,
  COALESCE(SUM(CASE WHEN PAGAMENT IS NULL THEN 1 ELSE 0 END), 0) AS members_without_paid_projection
FROM web_dev.inscripcions
WHERE IDPAG = @pack_diagnostic_idpag
  AND TIPUS_INSC = 'P' AND `INSC CURS` IN ('0','1','M');

-- 2. Does the exact edition identified by each existing enrollment match
-- the CURRENT view predicate? Preserve all c.PUBLIC/ESTAT/i.ESTAT filters
-- to distinguish missing data from an unrelated public catalog Curs error.
SELECT
  COUNT(*) AS active_pack_enrollments_checked,
  COALESCE(SUM(CASE WHEN eligible_rows = 0 THEN 1 ELSE 0 END), 0)
    AS members_without_view_edition,
  COALESCE(SUM(CASE WHEN eligible_rows > 1 THEN 1 ELSE 0 END), 0)
    AS members_with_ambiguous_view_edition,
  COALESCE(SUM(CASE WHEN available_course_rows = 0 THEN 1 ELSE 0 END), 0)
    AS members_without_any_academic_course,
  COALESCE(SUM(CASE WHEN available_course_rows > 0 AND eligible_rows = 0
                    THEN 1 ELSE 0 END), 0)
    AS academic_course_exists_but_view_filter_rejects
FROM (
  SELECT
    (SELECT COUNT(*)
       FROM web_dev.curs AS c
       INNER JOIN web_dev.informacio AS inf ON inf.CODI_CURS = c.CURS
      WHERE c.ANY = p.ANY AND c.MES = p.MES AND c.CURS = p.CURS
        AND c.PUBLIC = 1 AND c.CURS <> 'PROVA'
        AND c.CURS NOT LIKE '%0%' AND c.ESTAT <> '0'
        AND inf.ESTAT = 1 AND c.CURS NOT LIKE '%JOR%'
    ) AS eligible_rows,
    (SELECT COUNT(*) FROM web_dev.curs AS c
      WHERE c.ANY = p.ANY AND c.MES = p.MES AND c.CURS = p.CURS
    ) AS available_course_rows
  FROM web_dev.inscripcions AS p
  WHERE p.IDPAG = @pack_diagnostic_idpag
    AND p.TIPUS_INSC = 'P' AND p.`INSC CURS` IN ('0','1','M')
) AS found;

-- 3. Physical presence of required read-model tables.
-- Presence does NOT prove a given ID_PACK has valid matching info_pack.
SELECT req.TABLE_NAME AS required_table, COALESCE(t.ENGINE, 'ABSENT') AS storage_engine
FROM (
  SELECT 'inscripcions' AS TABLE_NAME UNION ALL
  SELECT 'curs' UNION ALL
  SELECT 'informacio' UNION ALL
  SELECT 'amigable' UNION ALL
  SELECT 'info_pack'
) AS req
LEFT JOIN information_schema.TABLES AS t
 ON t.TABLE_SCHEMA = 'web_dev' AND t.TABLE_NAME = req.TABLE_NAME
ORDER BY req.TABLE_NAME;
