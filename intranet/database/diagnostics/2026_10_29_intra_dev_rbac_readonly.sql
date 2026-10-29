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
WITH RECURSIVE numbers(n) AS (
  SELECT 1 UNION ALL SELECT n+1 FROM numbers WHERE n < 255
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
  JOIN numbers ON rf.role_list <> ''
    AND numbers.n <= 1 + CHAR_LENGTH(rf.role_list)
                           - CHAR_LENGTH(REPLACE(rf.role_list, '|', ''))
), classified AS (
  SELECT t.origin, t.source_id, t.role_token,
    CASE WHEN NOT REGEXP_LIKE(t.role_token, '^(0|[1-9][0-9]{0,9})$', 'c') THEN 'INVALID_TOKEN'
         WHEN r.ID IS NULL THEN 'UNKNOWN_ROLE_ID'
         ELSE 'VALID' END AS token_status
  FROM tokens t LEFT JOIN intra_dev.rols r ON r.ID = CASE
    WHEN REGEXP_LIKE(t.role_token, '^(0|[1-9][0-9]{0,9})
)
SELECT origin, token_status, COUNT(*) AS token_count,
       COUNT(DISTINCT source_id) AS affected_resources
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

-- Extended parity/consumer preflight. SELECT ONLY, NEVER APPLY AS GRANTS.
-- Requires the populated current intra_dev. Counts are not permission approval.
-- A token with an unknown role remains in review even in partial-known mode.
SELECT 'LOGIN_COLLISIONS' AS check_id, COUNT(*) AS affected_groups
FROM (
  SELECT USUARI FROM intra_dev.usuaris GROUP BY USUARI HAVING COUNT(*) > 1
) grouped
UNION ALL
SELECT 'ROLE_NAME_COLLISIONS', COUNT(*) FROM (
  SELECT UPPER(ROL) AS role_name FROM intra_dev.rols
  GROUP BY UPPER(ROL) HAVING COUNT(*) > 1
) grouped
UNION ALL
SELECT 'DEV_USERS_WITH_NONEMPTY_PASSWORD', COUNT(*)
FROM intra_dev.usuaris WHERE PASSWORD IS NOT NULL AND PASSWORD <> ''
UNION ALL
SELECT 'DEV_PARAMS_WITH_NONEMPTY_VALUE', COUNT(*)
FROM intra_dev.params WHERE VALOR IS NOT NULL AND VALOR <> '';

-- Compare ALL normalized grants to known legacy ACL candidates by original IDs.
-- This does not infer the meaning of funcionalidades.ROLS: every such READ is
-- reported as REVIEW_FUNCTION_READ_SEMANTICS, even if its row already exists.
-- Unknown/invalid/repeated/overflow source tokens always require owner review.
WITH RECURSIVE
  ordinal(n) AS (
    SELECT 1 UNION ALL SELECT n + 1 FROM ordinal WHERE n < 255
  ),
  legacy_fields AS (
    SELECT 'USER_ROLE' AS kind, u.ID AS resource_id, COALESCE(u.ROLS, '') AS acl
      FROM intra_dev.usuaris u
    UNION ALL SELECT 'FUNC_READ', f.ID, COALESCE(f.ROLS, '')
      FROM intra_dev.funcionalitats f
    UNION ALL SELECT 'APARTAT_READ', a.ID, COALESCE(a.ROLS_VISUALITZAR, '')
      FROM intra_dev.apartats a
    UNION ALL SELECT 'APARTAT_WRITE', a.ID, COALESCE(a.ROLS_EDITAR, '')
      FROM intra_dev.apartats a
    UNION ALL SELECT 'APARTAT_SEND', a.ID, COALESCE(a.ROLS_ENVIAR_MSG, '')
      FROM intra_dev.apartats a
  ),
  token_rows AS (
    SELECT lf.kind, lf.resource_id,
           SUBSTRING_INDEX(SUBSTRING_INDEX(lf.acl, '|', ordinal.n), '|', -1) AS token
      FROM legacy_fields lf JOIN ordinal
        ON lf.acl <> '' AND ordinal.n <= 1 + CHAR_LENGTH(lf.acl)
          - CHAR_LENGTH(REPLACE(lf.acl, '|', ''))
  ),
  tagged AS (
    SELECT t.kind, t.resource_id, t.token, r.ID AS role_id,
      CASE WHEN NOT REGEXP_LIKE(t.token, '^(0|[1-9][0-9]{0,9})$', 'c')
                 THEN 'INVALID_TOKEN'
           WHEN r.ID IS NULL THEN 'UNKNOWN_ROLE'
           ELSE 'VALID' END AS token_state
      FROM token_rows t
      LEFT JOIN intra_dev.rols r
        ON r.ID = CASE WHEN REGEXP_LIKE(t.token, '^(0|[1-9][0-9]{0,9})$', 'c')
                  THEN CAST(t.token AS UNSIGNED) ELSE NULL END
  ),
  known_candidates AS (
    SELECT DISTINCT
      CASE WHEN kind='USER_ROLE' THEN 'intra_user_role'
           WHEN kind='FUNC_READ' THEN 'intra_role_permission'
           ELSE 'intra_apartat_permission' END AS relation_name,
      resource_id, role_id,
      CASE kind WHEN 'USER_ROLE' THEN 'ROLE'
                WHEN 'FUNC_READ' THEN 'READ'
                WHEN 'APARTAT_READ' THEN 'READ'
                WHEN 'APARTAT_WRITE' THEN 'WRITE'
                ELSE 'SEND_MESSAGE' END AS permission_name
      FROM tagged WHERE token_state = 'VALID'
  ),
  actual_grants AS (
    SELECT 'intra_user_role' AS relation_name, USUARI_ID AS resource_id,
           ROL_ID AS role_id, 'ROLE' AS permission_name
      FROM intra_dev.intra_user_role
    UNION ALL SELECT 'intra_apartat_permission', APARTAT_ID, ROL_ID, PERMISSION
      FROM intra_dev.intra_apartat_permission
    UNION ALL SELECT 'intra_role_permission', FUNCIONALITAT_ID, ROL_ID, PERMISSION
      FROM intra_dev.intra_role_permission
  ),
  deviations AS (
    SELECT c.relation_name,
           CASE WHEN c.relation_name='intra_role_permission'
                THEN 'MISSING_UNAPPROVED_READ_CANDIDATE' ELSE 'MISSING_CANDIDATE' END AS status
      FROM known_candidates c LEFT JOIN actual_grants a
        ON a.relation_name=c.relation_name AND a.resource_id=c.resource_id
           AND a.role_id=c.role_id AND a.permission_name=c.permission_name
      WHERE a.role_id IS NULL
    UNION ALL
    SELECT a.relation_name, 'EXTRA_EXISTING_GRANT'
      FROM actual_grants a LEFT JOIN known_candidates c
        ON a.relation_name=c.relation_name AND a.resource_id=c.resource_id
           AND a.role_id=c.role_id AND a.permission_name=c.permission_name
      WHERE c.role_id IS NULL
    UNION ALL
    SELECT 'intra_role_permission', 'REVIEW_FUNCTION_READ_SEMANTICS'
      FROM known_candidates WHERE relation_name='intra_role_permission'
    UNION ALL
    SELECT kind, token_state FROM tagged WHERE token_state <> 'VALID'
    UNION ALL
    SELECT kind, 'REVIEW_REPEATED_ROLE_TOKEN'
      FROM tagged GROUP BY kind, resource_id, token HAVING COUNT(*) > 1
    UNION ALL
    SELECT kind, 'REVIEW_ROLE_TOKEN_OVERFLOW'
      FROM legacy_fields
      WHERE 1 + CHAR_LENGTH(acl) - CHAR_LENGTH(REPLACE(acl, '|', '')) > 255
  )
SELECT relation_name, status, COUNT(*) AS affected_rows
  FROM deviations
 GROUP BY relation_name, status
 ORDER BY relation_name, status;

-- Reference checks: these are review counters, not asserted foreign keys.
-- The historical meaning of functionalities.APARTAT and ID_FUNCIO must be
-- confirmed by the live PHP consumer before interpreting unmatched values.
SELECT 'APARTAT_PARENT_ABSENT' AS check_id, COUNT(*) AS affected_rows
  FROM intra_dev.apartats a
  LEFT JOIN intra_dev.apartats p ON p.ID = a.ID_NIVELL_PARE
 WHERE a.ID_NIVELL_PARE <> 0 AND p.ID IS NULL
UNION ALL
SELECT 'FUNC_ID_APARTAT_FUNCIO_NOT_IN_MENU_NONZERO', COUNT(*)
  FROM intra_dev.funcionalitats f
  LEFT JOIN intra_dev.apartats a ON a.ID = f.ID_APARTAT_FUNCIO
 WHERE f.ID_APARTAT_FUNCIO <> 0 AND a.ID IS NULL
UNION ALL
SELECT 'FUNC_APARTAT_VALUE_NOT_IN_MENU_REVIEW_ONLY', COUNT(*)
  FROM intra_dev.funcionalitats f
  LEFT JOIN intra_dev.apartats a ON a.ID = f.APARTAT
 WHERE a.ID IS NULL
UNION ALL
SELECT 'ENTITY_RESPONSIBLE_NOT_IN_VERSION_CATALOG', COUNT(*)
  FROM intra_dev.entitats e
 WHERE e.ID_RESP <> 0 AND NOT EXISTS
   (SELECT 1 FROM intra_dev.entitats_resp r WHERE r.ID_RESP = e.ID_RESP);
, 'c')
    THEN CAST(t.role_token AS UNSIGNED) ELSE NULL END
)
SELECT origin, token_status, COUNT(*) AS token_count,
       COUNT(DISTINCT source_id) AS affected_resources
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

-- Extended parity/consumer preflight. SELECT ONLY, NEVER APPLY AS GRANTS.
-- Requires the populated current intra_dev. Counts are not permission approval.
-- A token with an unknown role remains in review even in partial-known mode.
SELECT 'LOGIN_COLLISIONS' AS check_id, COUNT(*) AS affected_groups
FROM (
  SELECT USUARI FROM intra_dev.usuaris GROUP BY USUARI HAVING COUNT(*) > 1
) grouped
UNION ALL
SELECT 'ROLE_NAME_COLLISIONS', COUNT(*) FROM (
  SELECT UPPER(ROL) AS role_name FROM intra_dev.rols
  GROUP BY UPPER(ROL) HAVING COUNT(*) > 1
) grouped
UNION ALL
SELECT 'DEV_USERS_WITH_NONEMPTY_PASSWORD', COUNT(*)
FROM intra_dev.usuaris WHERE PASSWORD IS NOT NULL AND PASSWORD <> ''
UNION ALL
SELECT 'DEV_PARAMS_WITH_NONEMPTY_VALUE', COUNT(*)
FROM intra_dev.params WHERE VALOR IS NOT NULL AND VALOR <> '';

-- Compare ALL normalized grants to known legacy ACL candidates by original IDs.
-- This does not infer the meaning of funcionalidades.ROLS: every such READ is
-- reported as REVIEW_FUNCTION_READ_SEMANTICS, even if its row already exists.
-- Unknown/invalid/repeated/overflow source tokens always require owner review.
WITH RECURSIVE
  ordinal(n) AS (
    SELECT 1 UNION ALL SELECT n + 1 FROM ordinal WHERE n < 255
  ),
  legacy_fields AS (
    SELECT 'USER_ROLE' AS kind, u.ID AS resource_id, COALESCE(u.ROLS, '') AS acl
      FROM intra_dev.usuaris u
    UNION ALL SELECT 'FUNC_READ', f.ID, COALESCE(f.ROLS, '')
      FROM intra_dev.funcionalitats f
    UNION ALL SELECT 'APARTAT_READ', a.ID, COALESCE(a.ROLS_VISUALITZAR, '')
      FROM intra_dev.apartats a
    UNION ALL SELECT 'APARTAT_WRITE', a.ID, COALESCE(a.ROLS_EDITAR, '')
      FROM intra_dev.apartats a
    UNION ALL SELECT 'APARTAT_SEND', a.ID, COALESCE(a.ROLS_ENVIAR_MSG, '')
      FROM intra_dev.apartats a
  ),
  token_rows AS (
    SELECT lf.kind, lf.resource_id,
           SUBSTRING_INDEX(SUBSTRING_INDEX(lf.acl, '|', ordinal.n), '|', -1) AS token
      FROM legacy_fields lf JOIN ordinal
        ON lf.acl <> '' AND ordinal.n <= 1 + CHAR_LENGTH(lf.acl)
          - CHAR_LENGTH(REPLACE(lf.acl, '|', ''))
  ),
  tagged AS (
    SELECT t.kind, t.resource_id, t.token, r.ID AS role_id,
      CASE WHEN NOT REGEXP_LIKE(t.token, '^(0|[1-9][0-9]{0,9})$', 'c')
                 THEN 'INVALID_TOKEN'
           WHEN r.ID IS NULL THEN 'UNKNOWN_ROLE'
           ELSE 'VALID' END AS token_state
      FROM token_rows t
      LEFT JOIN intra_dev.rols r
        ON r.ID = CASE WHEN REGEXP_LIKE(t.token, '^(0|[1-9][0-9]{0,9})$', 'c')
                  THEN CAST(t.token AS UNSIGNED) ELSE NULL END
  ),
  known_candidates AS (
    SELECT DISTINCT
      CASE WHEN kind='USER_ROLE' THEN 'intra_user_role'
           WHEN kind='FUNC_READ' THEN 'intra_role_permission'
           ELSE 'intra_apartat_permission' END AS relation_name,
      resource_id, role_id,
      CASE kind WHEN 'USER_ROLE' THEN 'ROLE'
                WHEN 'FUNC_READ' THEN 'READ'
                WHEN 'APARTAT_READ' THEN 'READ'
                WHEN 'APARTAT_WRITE' THEN 'WRITE'
                ELSE 'SEND_MESSAGE' END AS permission_name
      FROM tagged WHERE token_state = 'VALID'
  ),
  actual_grants AS (
    SELECT 'intra_user_role' AS relation_name, USUARI_ID AS resource_id,
           ROL_ID AS role_id, 'ROLE' AS permission_name
      FROM intra_dev.intra_user_role
    UNION ALL SELECT 'intra_apartat_permission', APARTAT_ID, ROL_ID, PERMISSION
      FROM intra_dev.intra_apartat_permission
    UNION ALL SELECT 'intra_role_permission', FUNCIONALITAT_ID, ROL_ID, PERMISSION
      FROM intra_dev.intra_role_permission
  ),
  deviations AS (
    SELECT c.relation_name,
           CASE WHEN c.relation_name='intra_role_permission'
                THEN 'MISSING_UNAPPROVED_READ_CANDIDATE' ELSE 'MISSING_CANDIDATE' END AS status
      FROM known_candidates c LEFT JOIN actual_grants a
        ON a.relation_name=c.relation_name AND a.resource_id=c.resource_id
           AND a.role_id=c.role_id AND a.permission_name=c.permission_name
      WHERE a.role_id IS NULL
    UNION ALL
    SELECT a.relation_name, 'EXTRA_EXISTING_GRANT'
      FROM actual_grants a LEFT JOIN known_candidates c
        ON a.relation_name=c.relation_name AND a.resource_id=c.resource_id
           AND a.role_id=c.role_id AND a.permission_name=c.permission_name
      WHERE c.role_id IS NULL
    UNION ALL
    SELECT 'intra_role_permission', 'REVIEW_FUNCTION_READ_SEMANTICS'
      FROM known_candidates WHERE relation_name='intra_role_permission'
    UNION ALL
    SELECT kind, token_state FROM tagged WHERE token_state <> 'VALID'
    UNION ALL
    SELECT kind, 'REVIEW_REPEATED_ROLE_TOKEN'
      FROM tagged GROUP BY kind, resource_id, token HAVING COUNT(*) > 1
    UNION ALL
    SELECT kind, 'REVIEW_ROLE_TOKEN_OVERFLOW'
      FROM legacy_fields
      WHERE 1 + CHAR_LENGTH(acl) - CHAR_LENGTH(REPLACE(acl, '|', '')) > 255
  )
SELECT relation_name, status, COUNT(*) AS affected_rows
  FROM deviations
 GROUP BY relation_name, status
 ORDER BY relation_name, status;

-- Reference checks: these are review counters, not asserted foreign keys.
-- The historical meaning of functionalities.APARTAT and ID_FUNCIO must be
-- confirmed by the live PHP consumer before interpreting unmatched values.
SELECT 'APARTAT_PARENT_ABSENT' AS check_id, COUNT(*) AS affected_rows
  FROM intra_dev.apartats a
  LEFT JOIN intra_dev.apartats p ON p.ID = a.ID_NIVELL_PARE
 WHERE a.ID_NIVELL_PARE <> 0 AND p.ID IS NULL
UNION ALL
SELECT 'FUNC_ID_APARTAT_FUNCIO_NOT_IN_MENU_NONZERO', COUNT(*)
  FROM intra_dev.funcionalitats f
  LEFT JOIN intra_dev.apartats a ON a.ID = f.ID_APARTAT_FUNCIO
 WHERE f.ID_APARTAT_FUNCIO <> 0 AND a.ID IS NULL
UNION ALL
SELECT 'FUNC_APARTAT_VALUE_NOT_IN_MENU_REVIEW_ONLY', COUNT(*)
  FROM intra_dev.funcionalitats f
  LEFT JOIN intra_dev.apartats a ON a.ID = f.APARTAT
 WHERE a.ID IS NULL
UNION ALL
SELECT 'ENTITY_RESPONSIBLE_NOT_IN_VERSION_CATALOG', COUNT(*)
  FROM intra_dev.entitats e
 WHERE e.ID_RESP <> 0 AND NOT EXISTS
   (SELECT 1 FROM intra_dev.entitats_resp r WHERE r.ID_RESP = e.ID_RESP);
