-- INTRA_DEV / REVIEW ONLY / NOT APPLIED.
-- This repairs the invalid 29-Oct draft, which contained a broken JSON_TABLE
-- expression and repeated trailing SQL. Never run the superseded text.
-- This file intentionally creates NO permissions for functions or menu items.
-- Existing legacy ROLS values are never rewritten or guessed.
-- Current source (28/10) has unknown 10,11,12,72, malformed role expressions
-- and a user with role 0; the constraints below therefore yield ZERO inserts.
-- Authorization requires reviewed role semantics and independent approval.
-- Operators must stop INTRA writers, verify restored snapshot SHA, all PK/FKs,
-- validate source membership mappings, backup and restore before any DML.
-- This SQL does NOT SET its own approval variables.
SELECT DATABASE() AS selected_schema,
       @@SESSION.sql_mode AS sql_mode,
       @@SESSION.foreign_key_checks AS foreign_key_checks,
       @@SESSION.unique_checks AS unique_checks;
SELECT COUNT(*) AS invalid_source_role_expression_count
FROM (
 SELECT ROLS AS role_list FROM usuaris
 UNION ALL SELECT ROLS FROM funcionalitats
 UNION ALL SELECT ROLS_VISUALITZAR FROM apartats
 UNION ALL SELECT ROLS_EDITAR FROM apartats
 UNION ALL SELECT ROLS_ENVIAR_MSG FROM apartats
) AS src
WHERE src.role_list IS NULL OR
      src.role_list NOT REGEXP '^[0-9]{1,9}([|][0-9]{1,9})*$';
START TRANSACTION;
INSERT INTO intra_user_role (USUARI_ID, ROL_ID)
SELECT DISTINCT u.ID, parsed.ROL_ID
FROM usuaris AS u
JOIN JSON_TABLE(
 CASE WHEN u.ROLS REGEXP '^[0-9]{1,9}([|][0-9]{1,9})*$'
 THEN CONCAT('[', REPLACE(u.ROLS, '|', ','), ']')
 ELSE '[]' END,
 '$[*]' COLUMNS (ROL_ID INT PATH '$')
) AS parsed ON TRUE
INNER JOIN rols AS r ON r.ID = parsed.ROL_ID
WHERE DATABASE() = 'intra_dev'
 AND @PRISMA_MIGRATION_APPROVED = 'APPROVE_HISTORICAL_COPY_IN_DEV_ONLY'
 AND @PRISMA_ROLE_ASSIGNMENT_REVIEWED = 'APPROVE_REVIEWED_INTRA_ROLE_ASSIGNMENTS'
 AND @PRISMA_INTRANET_DUMP_SHA256 = '9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d'
 AND FIND_IN_SET('STRICT_ALL_TABLES', @@SESSION.sql_mode) > 0
 AND @@SESSION.foreign_key_checks = 1
 AND @@SESSION.unique_checks = 1
 AND (SELECT ENGINE FROM information_schema.TABLES
      WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='intra_user_role') = 'InnoDB'
 -- Refuse ANY malformed expression in all three legacy permission sources.
 AND NOT EXISTS (
   SELECT 1 FROM (
     SELECT ROLS AS role_list FROM usuaris
     UNION ALL SELECT ROLS FROM funcionalitats
     UNION ALL SELECT ROLS_VISUALITZAR FROM apartats
     UNION ALL SELECT ROLS_EDITAR FROM apartats
     UNION ALL SELECT ROLS_ENVIAR_MSG FROM apartats
   ) AS expressions
   WHERE expressions.role_list IS NULL
      OR expressions.role_list NOT REGEXP '^[0-9]{1,9}([|][0-9]{1,9})*$'
 )
 -- An existing but semantically ambiguous role zero is NOT a grant.
 AND NOT EXISTS (
   SELECT 1 FROM usuaris AS x
   JOIN JSON_TABLE(
     CASE WHEN x.ROLS REGEXP '^[0-9]{1,9}([|][0-9]{1,9})*$'
       THEN CONCAT('[', REPLACE(x.ROLS, '|', ','), ']')
       ELSE '[]' END,
     '$[*]' COLUMNS (ROL_ID INT PATH '$')
   ) AS tokens ON TRUE
   WHERE tokens.ROL_ID = 0
 )
 -- Every referenced source role MUST exist in the canonical role catalog.
 AND NOT EXISTS (
   SELECT 1 FROM (
     SELECT ROLS AS role_list FROM usuaris
     UNION ALL SELECT ROLS FROM funcionalitats
     UNION ALL SELECT ROLS_VISUALITZAR FROM apartats
     UNION ALL SELECT ROLS_EDITAR FROM apartats
     UNION ALL SELECT ROLS_ENVIAR_MSG FROM apartats
   ) AS src
   JOIN JSON_TABLE(
     CASE WHEN src.role_list REGEXP '^[0-9]{1,9}([|][0-9]{1,9})*$'
       THEN CONCAT('[', REPLACE(src.role_list, '|', ','), ']')
       ELSE '[]' END,
     '$[*]' COLUMNS (ROL_ID INT PATH '$')
   ) AS tokens ON TRUE
   LEFT JOIN rols AS known ON known.ID = tokens.ROL_ID
   WHERE known.ID IS NULL
 )
 -- Repeated role IDs within one user's role list require review.
 AND NOT EXISTS (
   SELECT 1 FROM usuaris AS x
   JOIN JSON_TABLE(
     CASE WHEN x.ROLS REGEXP '^[0-9]{1,9}([|][0-9]{1,9})*$'
       THEN CONCAT('[', REPLACE(x.ROLS, '|', ','), ']')
       ELSE '[]' END,
     '$[*]' COLUMNS (ROL_ID INT PATH '$')
   ) AS tokens ON TRUE
   GROUP BY x.ID, tokens.ROL_ID HAVING COUNT(*) > 1
 )
 -- No orphaned or conflicting grants already present.
 AND NOT EXISTS (
   SELECT 1 FROM intra_user_role AS old
   LEFT JOIN usuaris AS existing_user ON existing_user.ID=old.USUARI_ID
   LEFT JOIN rols AS existing_role ON existing_role.ID=old.ROL_ID
   WHERE existing_user.ID IS NULL OR existing_role.ID IS NULL
 )
 AND NOT EXISTS (
   SELECT 1 FROM intra_user_role AS current
   WHERE current.USUARI_ID=u.ID AND current.ROL_ID=parsed.ROL_ID
 );
SELECT ROW_COUNT() AS rows_inserted_only_if_full_role_catalog_is_reconciled;
COMMIT;
-- A zero insertion count is NOT a successful backfill. Run postflight and
-- separately approve semantic ACL permissions before activating INTRA.
