-- INTRA_DEV · role/source coverage, SELECT-ONLY. Do not derive grants yet.
-- Values with unrecognized role IDs, leading/trailing or repeated "|" BLOCK
-- the authorization backfill; keep historical text intact until reviewed.
SELECT DATABASE() AS selected_schema;
WITH role_lists AS (
 SELECT 'USER' AS source_kind, ID AS source_id, ROLS AS role_list FROM usuaris
 UNION ALL SELECT 'FUNCTION', ID, ROLS FROM funcionalitats
 UNION ALL SELECT 'MENU_VIEW', ID, ROLS_VISUALITZAR FROM apartats
 UNION ALL SELECT 'MENU_EDIT', ID, ROLS_EDITAR FROM apartats
 UNION ALL SELECT 'MENU_MESSAGE', ID, ROLS_ENVIAR_MSG FROM apartats
)
SELECT source_kind, COUNT(*) AS malformed_role_expressions
FROM role_lists
WHERE role_list IS NULL OR role_list NOT REGEXP '^[0-9]+([|][0-9]+)*$'
GROUP BY source_kind ORDER BY source_kind;

WITH role_lists AS (
 SELECT 'USER' AS source_kind, ID AS source_id, ROLS AS role_list FROM usuaris
 UNION ALL SELECT 'FUNCTION', ID, ROLS FROM funcionalitats
 UNION ALL SELECT 'MENU_VIEW', ID, ROLS_VISUALITZAR FROM apartats
 UNION ALL SELECT 'MENU_EDIT', ID, ROLS_EDITAR FROM apartats
 UNION ALL SELECT 'MENU_MESSAGE', ID, ROLS_ENVIAR_MSG FROM apartats
),
tokens AS (
 SELECT raw.source_kind, j.ROL_ID
 FROM role_lists raw
 JOIN JSON_TABLE(
  CASE WHEN raw.role_list REGEXP '^[0-9]+([|][0-9]+)*$'
   THEN CONCAT('[', REPLACE(raw.role_list,'|',','), ']')
   ELSE '[]' END,
  '$[*]' COLUMNS (ROL_ID INT PATH '$')
 ) j ON TRUE
)
SELECT tokens.source_kind,tokens.ROL_ID, COUNT(*) AS references_without_role
FROM tokens LEFT JOIN rols r ON r.ID=tokens.ROL_ID
WHERE r.ID IS NULL
GROUP BY tokens.source_kind,tokens.ROL_ID
ORDER BY tokens.source_kind,tokens.ROL_ID;

SELECT 'intra_user_role' AS destination,COUNT(*) AS existing_rows FROM intra_user_role
UNION ALL SELECT 'intra_role_permission',COUNT(*) FROM intra_role_permission
UNION ALL SELECT 'intra_apartat_permission',COUNT(*) FROM intra_apartat_permission
UNION ALL SELECT 'intra_sif_action_journal',COUNT(*) FROM intra_sif_action_journal
UNION ALL SELECT 'notificacions',COUNT(*) FROM notificacions
UNION ALL SELECT 'notificacions_usuaris',COUNT(*) FROM notificacions_usuaris;


-- Additional SELECT-only controls: ambiguous zero, repeated IDs and full
-- source record coverage. Counts only; do NOT export user emails or names.
WITH role_lists AS (
 SELECT 'USER' AS source_kind, ID AS source_id, ROLS AS role_list FROM usuaris
 UNION ALL SELECT 'FUNCTION', ID, ROLS FROM funcionalitats
 UNION ALL SELECT 'MENU_VIEW', ID, ROLS_VISUALITZAR FROM apartats
 UNION ALL SELECT 'MENU_EDIT', ID, ROLS_EDITAR FROM apartats
 UNION ALL SELECT 'MENU_MESSAGE', ID, ROLS_ENVIAR_MSG FROM apartats
), tokens AS (
 SELECT raw.source_kind,raw.source_id, jt.ROL_ID
 FROM role_lists AS raw
 JOIN JSON_TABLE(
  CASE WHEN raw.role_list REGEXP '^[0-9]{1,9}([|][0-9]{1,9})*$'
   THEN CONCAT('[',REPLACE(raw.role_list,'|',','),']')
   ELSE '[]' END,
  '$[*]' COLUMNS(ROL_ID INT PATH '$')
 ) AS jt ON TRUE
), duplicates AS (
 SELECT source_kind,source_id,ROL_ID,COUNT(*) AS occurrences
 FROM tokens GROUP BY source_kind,source_id,ROL_ID HAVING COUNT(*)>1
)
SELECT 'ZERO_ROLE' AS check_code,source_kind,COUNT(*) AS affected
 FROM tokens WHERE ROL_ID=0 GROUP BY source_kind
UNION ALL
SELECT 'DUPLICATE_ROLE_IN_ONE_RECORD',source_kind,COUNT(*)
 FROM duplicates GROUP BY source_kind
ORDER BY check_code,source_kind;

SELECT TABLE_NAME,ENGINE,TABLE_ROWS
 FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE()
   AND TABLE_NAME IN ('rols','usuaris','funcionalitats','apartats',
                      'intra_user_role','intra_role_permission',
                      'intra_apartat_permission')
 ORDER BY TABLE_NAME;
