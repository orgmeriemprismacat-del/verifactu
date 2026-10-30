-- INTRA_DEV RBAC + NEW TABLES | READ ONLY | MySQL 8 | 2026-10-29
-- No personal fields returned; never run on production.
SELECT DATABASE() AS connected_database, VERSION() AS mysql_version;

SELECT 'rols' AS relation_name, COUNT(*) AS n FROM intra_dev.rols
UNION ALL SELECT 'usuaris', COUNT(*) FROM intra_dev.usuaris
UNION ALL SELECT 'apartats', COUNT(*) FROM intra_dev.apartats
UNION ALL SELECT 'funcionalitats', COUNT(*) FROM intra_dev.funcionalitats
UNION ALL SELECT 'motiu_canvi', COUNT(*) FROM intra_dev.motiu_canvi
UNION ALL SELECT 'params', COUNT(*) FROM intra_dev.params
UNION ALL SELECT 'entitats', COUNT(*) FROM intra_dev.entitats
UNION ALL SELECT 'entitats_resp', COUNT(*) FROM intra_dev.entitats_resp
UNION ALL SELECT 'pendents', COUNT(*) FROM intra_dev.pendents
UNION ALL SELECT 'xarxes_dates', COUNT(*) FROM intra_dev.xarxes_dates
UNION ALL SELECT 'codis_errors_intranet', COUNT(*) FROM intra_dev.codis_errors_intranet
UNION ALL SELECT 'intra_user_role', COUNT(*) FROM intra_dev.intra_user_role
UNION ALL SELECT 'intra_apartat_permission', COUNT(*) FROM intra_dev.intra_apartat_permission
UNION ALL SELECT 'intra_role_permission', COUNT(*) FROM intra_dev.intra_role_permission
UNION ALL SELECT 'intra_sif_action_journal', COUNT(*) FROM intra_dev.intra_sif_action_journal
UNION ALL SELECT 'notificacions', COUNT(*) FROM intra_dev.notificacions
UNION ALL SELECT 'notificacions_usuaris', COUNT(*) FROM intra_dev.notificacions_usuaris;

-- Role strings in legacy PHP are literal '|' separated tokens. Do not
-- silently canonicalize unknown roles or grant additional permissions.
-- Repeated known tokens are REVIEW, as in the canonical Python owner tool.
-- Malformed/unknown tokens keep their own classification even when repeated.
WITH RECURSIVE numbers(n) AS (
  SELECT 1 UNION ALL SELECT n+1 FROM numbers WHERE n < 51
), role_fields AS (
  SELECT 'USUARI' AS origin, u.ID AS source_id, COALESCE(u.ROLS,'') AS role_list
  FROM intra_dev.usuaris u
  UNION ALL SELECT 'FUNCIONALITAT', f.ID, f.ROLS FROM intra_dev.funcionalitats f
  UNION ALL SELECT 'APARTAT_READ', a.ID, a.ROLS_VISUALITZAR FROM intra_dev.apartats a
  UNION ALL SELECT 'APARTAT_WRITE', a.ID, a.ROLS_EDITAR FROM intra_dev.apartats a
  UNION ALL SELECT 'APARTAT_SEND_MESSAGE', a.ID, a.ROLS_ENVIAR_MSG FROM intra_dev.apartats a
), tokens AS (
  SELECT rf.origin, rf.source_id,
         SUBSTRING_INDEX(SUBSTRING_INDEX(rf.role_list, '|', numbers.n), '|', -1) AS role_token
  FROM role_fields rf
  JOIN numbers ON CHAR_LENGTH(rf.role_list) > 0
    AND numbers.n <= 1 + CHAR_LENGTH(rf.role_list)
                           - CHAR_LENGTH(REPLACE(rf.role_list, '|', ''))
), token_counts AS (
  -- Preserve literal tokens: PAD SPACE collation must not merge '1' and '1 '.
  -- MIN keeps a textual value for REGEXP; each binary group is byte-identical.
  SELECT origin, source_id, MIN(role_token) AS role_token, COUNT(*) AS occurrences
  FROM tokens GROUP BY origin, source_id, CAST(role_token AS BINARY)
), classified AS (
  SELECT t.origin, t.source_id, t.role_token, t.occurrences,
    CASE WHEN NOT REGEXP_LIKE(t.role_token, '^(0|[1-9][0-9]{0,9})$', 'c')
               OR REGEXP_LIKE(t.role_token, '[^0-9]', 'c') THEN 'INVALID_TOKEN'
         WHEN r.ID IS NULL THEN 'UNKNOWN_ROLE_ID'
         WHEN t.occurrences > 1 THEN 'REPEATED_TOKEN'
         ELSE 'VALID' END AS token_status
  FROM token_counts t LEFT JOIN intra_dev.rols r ON r.ID = CAST(t.role_token AS UNSIGNED)
)
SELECT origin, token_status, SUM(occurrences) AS token_count,
       COUNT(DISTINCT source_id) AS affected_resources,
       SUM(CASE WHEN token_status='REPEATED_TOKEN' THEN occurrences-1 ELSE 0 END)
         AS repeated_extra_tokens
FROM classified GROUP BY origin, token_status ORDER BY origin, token_status;

SELECT COUNT(*) AS duplicated_login_groups FROM (
  SELECT USUARI FROM intra_dev.usuaris GROUP BY USUARI HAVING COUNT(*) > 1
) t;
SELECT COUNT(*) AS user_rows_without_roles FROM intra_dev.usuaris
WHERE ROLS IS NULL OR ROLS = '';

-- No automatic recipient allocation, fiscal journal or history backfill.
SELECT ORIGEN_SISTEMA, CATEGORIA, COUNT(*) AS notifications,
       SUM(ESTAT_ORIGEN IS NULL) AS without_origin_status
FROM intra_dev.notificacions GROUP BY ORIGEN_SISTEMA, CATEGORIA
ORDER BY ORIGEN_SISTEMA, CATEGORIA;
SELECT COUNT(*) AS recipients_without_current_role FROM intra_dev.notificacions_usuaris nu
WHERE NOT EXISTS (SELECT 1 FROM intra_dev.intra_user_role ur
                  WHERE ur.USUARI_ID = nu.USUARI_ID);
SELECT COUNT(*) AS old_course_changes_without_sif_event FROM intra_dev.motiu_canvi
WHERE SIF_UUID_EVENT IS NULL;
SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME IN ('intra_user_role','intra_role_permission','intra_apartat_permission',
                     'intra_sif_action_journal','notificacions_usuaris')
ORDER BY TABLE_NAME, CONSTRAINT_NAME;
