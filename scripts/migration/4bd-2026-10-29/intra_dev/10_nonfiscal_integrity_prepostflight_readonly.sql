-- INTRA_DEV administrative and course-change source checks; SELECT ONLY.
-- No cross-server JOIN to WEB_DEV and no guessed SIF UUID.
SELECT DATABASE() AS selected_schema;
SELECT 'motiu_canvi' AS table_name,COUNT(*) AS rows_count FROM motiu_canvi
UNION ALL SELECT 'usuaris',COUNT(*) FROM usuaris
UNION ALL SELECT 'rols',COUNT(*) FROM rols
UNION ALL SELECT 'apartats',COUNT(*) FROM apartats
UNION ALL SELECT 'funcionalitats',COUNT(*) FROM funcionalitats
UNION ALL SELECT 'entitats',COUNT(*) FROM entitats
UNION ALL SELECT 'entitats_resp',COUNT(*) FROM entitats_resp;
SELECT COUNT(*) AS invalid_course_change_source_enrollment_id
FROM motiu_canvi WHERE ID_INSC IS NULL OR ID_INSC<=0;
SELECT COUNT(*) AS historical_course_changes_without_sif_event
FROM motiu_canvi WHERE SIF_UUID_EVENT IS NULL;
-- A NULL UUID is historical unknown, NEVER permission to invent a fiscal event.
SELECT COUNT(*) AS users_without_password_hash
FROM usuaris WHERE PASSWORD='';
-- Imported users are intentionally inert; enabling login needs separate approval.
SELECT COUNT(*) AS existing_user_roles FROM intra_user_role;
SELECT COUNT(*) AS existing_function_grants FROM intra_role_permission;
SELECT COUNT(*) AS existing_menu_grants FROM intra_apartat_permission;
SELECT COUNT(*) AS existing_sif_action_events FROM intra_sif_action_journal;
SELECT COUNT(*) AS existing_notifications FROM notificacions;
SELECT COUNT(*) AS existing_notification_recipients FROM notificacions_usuaris;
-- Events, grants and notifications are never manufactured from legacy text.

-- Optional UC023 temporal responsible-contact diagnostic, still SELECT ONLY.
-- The source already separates entitats and all entitats_resp versions.
-- Replace only the NULL below with reviewed QUOTED DATETIME TEXT, for example
-- 'YYYY-MM-DD HH:MM:SS.ffffff', then use the SAME literal
-- for both separately selected exports/schemas. There is no current-time or
-- timezone default. NULL means NOT ASSESSED and every diagnostic count is NULL.
-- Do not pre-CAST the supplied text: an invalid CAST can become SQL NULL and
-- hide the distinction between omitted input and an invalid supplied instant.
-- Expected physical fields are canonical INT IDs and DATETIME validity fields.
-- Canonical reader: intranet/Uc023BillingEntityReadModel.php, DATAI <= instant
-- AND (DATAF IS NULL OR DATAF >= instant), inclusive at BOTH endpoints.
-- A missing/ambiguous candidate is REVIEW, never permission to change ID_RESP,
-- merge versions, invent a date/contact, confirm a fiscal party or add a FK.
WITH supplied_parameter AS (
  SELECT NULL AS as_of_text
), parsed_parameter AS (
  SELECT as_of_text,
    CASE WHEN REGEXP_LIKE(as_of_text,
      '^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}([.][0-9]{1,6})?$', 'c')
      AND NOT REGEXP_LIKE(as_of_text,'[^0-9 .:-]','c') THEN
      CASE WHEN CAST(SUBSTRING(as_of_text,1,4) AS UNSIGNED) BETWEEN 1000 AND 9999
        AND CAST(SUBSTRING(as_of_text,6,2) AS UNSIGNED) BETWEEN 1 AND 12
        AND CAST(SUBSTRING(as_of_text,12,2) AS UNSIGNED) BETWEEN 0 AND 23
        AND CAST(SUBSTRING(as_of_text,15,2) AS UNSIGNED) BETWEEN 0 AND 59
        AND CAST(SUBSTRING(as_of_text,18,2) AS UNSIGNED) BETWEEN 0 AND 59 THEN
        CASE WHEN CAST(SUBSTRING(as_of_text,9,2) AS UNSIGNED)
          BETWEEN 1 AND DAYOFMONTH(LAST_DAY(CONCAT(SUBSTRING(as_of_text,1,7),'-01')))
          THEN CAST(as_of_text AS DATETIME(6)) END
      END
    END AS as_of_literal
  FROM supplied_parameter
), parameter_quality AS (
  SELECT as_of_literal,
    CASE WHEN as_of_text IS NULL THEN 'NOT_ASSESSED_EXPLICIT_AS_OF_REQUIRED'
      WHEN as_of_literal IS NULL THEN 'INVALID_AS_OF_LITERAL_REVIEW'
      ELSE 'EXPLICIT_DATETIME_LITERAL' END AS as_of_status
  FROM parsed_parameter
), parameters AS (
  SELECT CASE WHEN as_of_status='EXPLICIT_DATETIME_LITERAL' THEN as_of_literal END AS as_of_literal,
         as_of_status
  FROM parameter_quality
), version_literals AS (
  SELECT r.ID,r.ID_RESP,r.DATAI,r.DATAF,
    CASE WHEN r.DATAI IS NULL OR YEAR(r.DATAI)<1000
      OR MONTH(r.DATAI)=0 OR DAYOFMONTH(r.DATAI)=0
      OR LAST_DAY(r.DATAI) IS NULL OR DAYOFMONTH(r.DATAI)>DAYOFMONTH(LAST_DAY(r.DATAI))
      OR (r.DATAF IS NOT NULL AND (YEAR(r.DATAF)<1000
        OR MONTH(r.DATAF)=0 OR DAYOFMONTH(r.DATAF)=0
        OR LAST_DAY(r.DATAF) IS NULL OR DAYOFMONTH(r.DATAF)>DAYOFMONTH(LAST_DAY(r.DATAF))))
      THEN 1 ELSE 0 END AS invalid_window
  FROM entitats_resp r
), version_status AS (
  SELECT ID,ID_RESP,DATAI,DATAF,invalid_window,
    CASE WHEN invalid_window=0 AND DATAF IS NOT NULL AND DATAF<DATAI THEN 1 ELSE 0 END AS reversed_window
  FROM version_literals
), group_quality AS (
  SELECT ID_RESP,COUNT(*) AS version_rows,
         SUM(invalid_window+reversed_window>0) AS unqualified_rows
  FROM version_status WHERE ID_RESP>0 GROUP BY ID_RESP
), group_stats AS (
  SELECT COUNT(*) AS group_values,
         COALESCE(SUM(version_rows>1),0) AS multiversion_groups,
         COALESCE(SUM(unqualified_rows>0),0) AS unqualified_groups
  FROM group_quality
), entity_candidates AS (
  SELECT e.ID,e.ID_RESP,
    CASE WHEN e.ID_RESP IS NULL OR e.ID_RESP<=0 THEN 1 ELSE 0 END AS invalid_group,
    CASE WHEN e.ID_RESP>0 AND g.ID_RESP IS NULL THEN 1 ELSE 0 END AS missing_group,
    COALESCE(g.unqualified_rows,0) AS unqualified_windows,
    SUM(CASE WHEN v.invalid_window=0 AND v.reversed_window=0
      AND v.DATAI<=p.as_of_literal AND (v.DATAF IS NULL OR v.DATAF>=p.as_of_literal)
      THEN 1 ELSE 0 END) AS active_candidates
  FROM entitats e CROSS JOIN parameters p
  LEFT JOIN group_quality g ON g.ID_RESP=e.ID_RESP
  LEFT JOIN version_status v ON v.ID_RESP=e.ID_RESP AND e.ID_RESP>0
  GROUP BY e.ID,e.ID_RESP,g.ID_RESP,g.unqualified_rows
), entity_stats AS (
  SELECT COUNT(*) AS entity_rows,
    COALESCE(SUM(invalid_group),0) AS invalid_group_rows,
    COALESCE(SUM(missing_group),0) AS missing_group_rows,
    COALESCE(SUM(unqualified_windows>0),0) AS unqualified_window_rows,
    COALESCE(SUM(invalid_group=0 AND unqualified_windows=0 AND active_candidates=0),0) AS no_active,
    COALESCE(SUM(invalid_group=0 AND unqualified_windows=0 AND active_candidates=1),0) AS one_active,
    COALESCE(SUM(invalid_group=0 AND unqualified_windows=0 AND active_candidates>1),0) AS multiple_active
  FROM entity_candidates
), version_stats AS (
  SELECT COUNT(*) AS version_rows,
    COALESCE(SUM(ID_RESP IS NULL OR ID_RESP<=0),0) AS invalid_group_rows,
    COALESCE(SUM(invalid_window),0) AS invalid_window_rows,
    COALESCE(SUM(reversed_window),0) AS reversed_window_rows
  FROM version_status
), pair_stats AS (
  SELECT COALESCE(SUM(GREATEST(a.DATAI,b.DATAI)<LEAST(
      COALESCE(a.DATAF,CAST('9999-12-31 23:59:59.999999' AS DATETIME(6))),
      COALESCE(b.DATAF,CAST('9999-12-31 23:59:59.999999' AS DATETIME(6))))),0) AS strict_overlap_pairs,
    COALESCE(SUM(GREATEST(a.DATAI,b.DATAI)=LEAST(
      COALESCE(a.DATAF,CAST('9999-12-31 23:59:59.999999' AS DATETIME(6))),
      COALESCE(b.DATAF,CAST('9999-12-31 23:59:59.999999' AS DATETIME(6))))),0) AS boundary_touch_pairs
  FROM version_status a JOIN version_status b ON a.ID_RESP=b.ID_RESP AND a.ID<b.ID
  WHERE a.ID_RESP>0 AND a.invalid_window=0 AND b.invalid_window=0
    AND a.reversed_window=0 AND b.reversed_window=0
)
SELECT DATABASE() AS selected_schema,p.as_of_literal,
  'NOT_ASSERTED_DATETIME_LITERAL_COMPARISON' AS timezone_authority,
  CASE WHEN p.as_of_status<>'EXPLICIT_DATETIME_LITERAL' THEN p.as_of_status
    WHEN e.invalid_group_rows+e.unqualified_window_rows+v.invalid_group_rows
         +v.invalid_window_rows+v.reversed_window_rows>0 THEN 'UNQUALIFIED_REVIEW'
    ELSE 'PHP_REFERENCE_REVIEW_ONLY_NOT_FK_OR_FISCAL_CONFIRMATION' END AS diagnostic_status,
  CASE WHEN p.as_of_literal IS NOT NULL THEN e.entity_rows END AS entity_rows,
  CASE WHEN p.as_of_literal IS NOT NULL THEN v.version_rows END AS responsible_version_rows,
  CASE WHEN p.as_of_literal IS NOT NULL THEN gs.group_values END AS responsible_group_values,
  CASE WHEN p.as_of_literal IS NOT NULL THEN gs.multiversion_groups END AS multiversion_group_values,
  CASE WHEN p.as_of_literal IS NOT NULL THEN gs.unqualified_groups END AS unqualified_window_group_values,
  CASE WHEN p.as_of_literal IS NOT NULL THEN e.missing_group_rows END AS entity_missing_group_rows,
  CASE WHEN p.as_of_literal IS NOT NULL THEN e.invalid_group_rows END AS entity_group_id_review_rows,
  CASE WHEN p.as_of_literal IS NOT NULL THEN v.invalid_group_rows END AS responsible_group_id_review_rows,
  CASE WHEN p.as_of_literal IS NOT NULL THEN v.invalid_window_rows END AS invalid_window_rows,
  CASE WHEN p.as_of_literal IS NOT NULL THEN v.reversed_window_rows END AS reversed_window_rows,
  CASE WHEN p.as_of_literal IS NOT NULL THEN e.unqualified_window_rows END AS entity_unqualified_window_rows,
  CASE WHEN p.as_of_literal IS NOT NULL AND e.invalid_group_rows+e.unqualified_window_rows+v.invalid_group_rows=0
    THEN e.no_active END AS entity_no_active_candidate_rows,
  CASE WHEN p.as_of_literal IS NOT NULL AND e.invalid_group_rows+e.unqualified_window_rows+v.invalid_group_rows=0
    THEN e.one_active END AS entity_one_active_candidate_rows,
  CASE WHEN p.as_of_literal IS NOT NULL AND e.invalid_group_rows+e.unqualified_window_rows+v.invalid_group_rows=0
    THEN e.multiple_active END AS entity_multiple_active_candidate_rows,
  CASE WHEN p.as_of_literal IS NOT NULL AND v.invalid_group_rows+v.invalid_window_rows+v.reversed_window_rows=0
    THEN pairs.strict_overlap_pairs END AS strict_overlap_pairs,
  CASE WHEN p.as_of_literal IS NOT NULL AND v.invalid_group_rows+v.invalid_window_rows+v.reversed_window_rows=0
    THEN pairs.boundary_touch_pairs END AS inclusive_boundary_touch_pairs
FROM parameters p CROSS JOIN entity_stats e CROSS JOIN version_stats v
 CROSS JOIN group_stats gs CROSS JOIN pair_stats pairs;
