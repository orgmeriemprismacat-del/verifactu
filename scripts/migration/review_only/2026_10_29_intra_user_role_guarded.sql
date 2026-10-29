-- NOT APPLIED / PENDING ROLE-POLICY DECISION. INTRA_DEV ONLY.
-- Source users, roles, functions and menus are copied first, with original IDs.
-- This does NOT create intra_role_permission or intra_apartat_permission grants.
-- Current snapshot has unknown role IDs and malformed strings: NO-GO by default.
-- An ASSIGNED_AT date generated here is the migration time, not legacy grant time.
-- The operator must independently supply in the SAME session:
-- @PRISMA_ROLE_ASSIGNMENT_REVIEWED='APPROVE_REVIEWED_INTRA_ROLE_ASSIGNMENTS'
-- @PRISMA_INTRANET_DUMP_SHA256='9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d'
SELECT DATABASE() AS selected_schema;
START TRANSACTION;
INSERT INTO intra_user_role (USUARI_ID,ROL_ID)
SELECT DISTINCT u.ID,j.ROL_ID
FROM usuaris u
JOIN JSON_TABLE(
 CASE WHEN u.ROLS REGEXP '^[0-9]+([|][0-9]+)*$'
  THEN CONCAT('[',REPLACE(u.ROLS,'|',','),']')
  ELSE '[]' END,
 '$[*]' COLUMNS(ROL_ID INT PATH '$')
) j ON TRUE
INNER JOIN rols r ON r.ID=j.ROL_ID
WHERE DATABASE()='intra_dev'
  AND @PRISMA_ROLE_ASSIGNMENT_REVIEWED='APPROVE_REVIEWED_INTRA_ROLE_ASSIGNMENTS'
  AND @PRISMA_INTRANET_DUMP_SHA256='9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d'
  AND FIND_IN_SET('STRICT_ALL_TABLES',@@SESSION.sql_mode)>0
  AND @@SESSION.foreign_key_checks=1 AND @@SESSION.unique_checks=1
  AND NOT EXISTS (
    SELECT 1 FROM usuaris x
    WHERE x.ROLS IS NULL OR x.ROLS NOT REGEXP '^[0-9]+([|][0-9]+)*$'
  )
  AND NOT EXISTS (
    SELECT 1
    FROM usuaris x
    JOIN JSON_TABLE(CASE WHEN x.ROLS REGEXP '^[0-9]+([|][0-9]+)*
      '$[*]' COLUMNS(ROL_ID INT PATH '$')) xt ON TRUE
    LEFT JOIN rols rr ON rr.ID=xt.ROL_ID
    WHERE rr.ID IS NULL
  )
  AND NOT EXISTS (
    SELECT 1
    FROM usuaris x
    JOIN JSON_TABLE(CONCAT('[',REPLACE(x.ROLS,'|',','),']'),
      '$[*]' COLUMNS(ROL_ID INT PATH '$')) xt ON TRUE
    GROUP BY x.ID,xt.ROL_ID HAVING COUNT(*)>1
  )
  AND NOT EXISTS (
    SELECT 1 FROM intra_user_role e
    WHERE e.USUARI_ID=u.ID AND e.ROL_ID=j.ROL_ID
  );
SELECT ROW_COUNT() AS inserted_role_assignments;
COMMIT;
-- Every new grant still needs separate actor approval and a functional test.

      THEN CONCAT('[',REPLACE(x.ROLS,'|',','),']') ELSE '[]' END,
      '$[*]' COLUMNS(ROL_ID INT PATH '$')) xt ON TRUE
    LEFT JOIN rols rr ON rr.ID=xt.ROL_ID
    WHERE rr.ID IS NULL
  )
  AND NOT EXISTS (
    SELECT 1
    FROM usuaris x
    JOIN JSON_TABLE(CASE WHEN x.ROLS REGEXP '^[0-9]+([|][0-9]+)*
      '$[*]' COLUMNS(ROL_ID INT PATH '$')) xt ON TRUE
    GROUP BY x.ID,xt.ROL_ID HAVING COUNT(*)>1
  )
  AND NOT EXISTS (
    SELECT 1 FROM intra_user_role e
    WHERE e.USUARI_ID=u.ID AND e.ROL_ID=j.ROL_ID
  );
SELECT ROW_COUNT() AS inserted_role_assignments;
COMMIT;
-- Every new grant still needs separate actor approval and a functional test.

      THEN CONCAT('[',REPLACE(x.ROLS,'|',','),']') ELSE '[]' END,
      '$[*]' COLUMNS(ROL_ID INT PATH '$')) xt ON TRUE
    GROUP BY x.ID,xt.ROL_ID HAVING COUNT(*)>1
  )
  AND NOT EXISTS (
    SELECT 1 FROM intra_user_role e
    WHERE e.USUARI_ID=u.ID AND e.ROL_ID=j.ROL_ID
  );
SELECT ROW_COUNT() AS inserted_role_assignments;
COMMIT;
-- Every new grant still needs separate actor approval and a functional test.
