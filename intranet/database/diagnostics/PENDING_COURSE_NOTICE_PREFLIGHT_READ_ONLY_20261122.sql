-- INTRA DEV / PR #1957 — READ-ONLY manual SQL preflight.
-- Execute under an authorised operator in phpMyAdmin or equivalent.
-- No INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, GRANT, PROCEDURE or CALL.
-- Do NOT run the DDL migration before inspecting this output.
-- No student rows or personal addresses are queried.
-- Intended schema: intra_dev; every query uses schema-qualified metadata.

SELECT DATABASE() AS current_db,
       IF(DATABASE()='intra_dev','EXPECTED','SWITCH_TO_INTRA_DEV') AS db_identity;

SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME IN ('apartats','usuaris','intra_pending_course_notice_outbox')
ORDER BY TABLE_NAME;

SELECT COUNT(*) AS notice_route_matches,
       MIN(ID) AS notice_route_id,
       MIN(ROLS_VISUALITZAR) AS read_roles_min,
       MIN(ROLS_ENVIAR_MSG) AS send_roles_min
FROM intra_dev.apartats
WHERE BINARY URL=BINARY '/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php';

-- Check exact row, no permission changes:
SELECT ID, NOM, URL, ROLS_VISUALITZAR, ROLS_ENVIAR_MSG
FROM intra_dev.apartats
WHERE BINARY URL=BINARY '/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php'
LIMIT 2;

-- Navigation aliases must NOT become separate permission rows. Keep the existing
-- PHP URL as the single ACL key, including its ID, parent and all role columns.
-- If canonical_count != 1 or alias_count != 0, stop and reconcile manually;
-- never INSERT a second row or merge/extend roles automatically.
SELECT COUNT(CASE WHEN BINARY URL=BINARY '/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php' THEN 1 END) AS canonical_count,
       COUNT(CASE WHEN BINARY URL IN (BINARY '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/', BINARY '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents') THEN 1 END) AS alias_count
FROM intra_dev.apartats
WHERE BINARY URL IN (BINARY '/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php', BINARY '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/', BINARY '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents');

SELECT ID, NOM, URL, ID_NIVELL_PARE, ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG
FROM intra_dev.apartats
WHERE BINARY URL IN (BINARY '/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php', BINARY '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/', BINARY '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents')
ORDER BY ID;

-- Must have no existing incompatible outbox table before applying DDL:
SELECT COUNT(*) AS outbox_table_exists,
       GROUP_CONCAT(ENGINE) AS observed_engines
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME='intra_pending_course_notice_outbox';

-- If table already exists, compare its columns, status ENUM and binary collation
-- against the migration. Empty result is expected BEFORE first migration.
SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, COLLATION_NAME, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME='intra_pending_course_notice_outbox'
ORDER BY ORDINAL_POSITION;

SELECT INDEX_NAME, NON_UNIQUE, COLUMN_NAME, SEQ_IN_INDEX
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME='intra_pending_course_notice_outbox'
ORDER BY INDEX_NAME, SEQ_IN_INDEX;

-- DBA must run this under a suitably privileged account: an account without
-- TRIGGER metadata visibility might return 0 even when triggers exist.
SELECT TRIGGER_NAME, ACTION_TIMING, EVENT_MANIPULATION
FROM information_schema.TRIGGERS
WHERE EVENT_OBJECT_SCHEMA='intra_dev'
  AND EVENT_OBJECT_TABLE='intra_pending_course_notice_outbox'
ORDER BY TRIGGER_NAME;

-- Inspect the database account's grants in the SQL client separately. The
-- preparation account should have SELECT/INSERT on the ONE outbox; the
-- manually executed QA worker account SELECT/UPDATE on the ONE outbox.
-- Both must have zero privilege to UPDATE WEB.inscripcions or SIF fiscal data.
