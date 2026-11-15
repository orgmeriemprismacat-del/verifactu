-- WEB-DEV: high-water audit before raising the persistent IDPAG cursor.
-- READ ONLY. No PII or individual IDs. All tables are explicitly qualified
-- to avoid phpMyAdmin falling back to information_schema.
-- The singleton row ID=1 is NOT the next IDPAG.
SELECT s.ID AS singleton_row,
       s.LAST_IDPAG AS last_reserved_idpag,
       COALESCE((SELECT MAX(i.IDPAG) FROM web_dev.inscripcions i), 0)
           AS max_web_dev_inscripcions,
       COALESCE((SELECT MAX(r.IDPAG) FROM web_dev.respGrups r), 0)
           AS max_web_dev_respGrups
FROM web_dev.idpag_sequence s
WHERE s.ID=1;

-- IDPAG columns in WEB/known legacy schema, to verify destination range
-- (the historic WEB baseline uses signed INT, not BIGINT).
SELECT c.TABLE_SCHEMA, c.TABLE_NAME, c.COLUMN_NAME,
       c.COLUMN_TYPE, c.IS_NULLABLE
FROM information_schema.COLUMNS c
WHERE c.TABLE_SCHEMA IN ('web_dev','gestio')
  AND c.TABLE_NAME IN ('inscripcions','respGrups','idpag_sequence')
  AND c.COLUMN_NAME IN ('IDPAG','LAST_IDPAG')
ORDER BY c.TABLE_SCHEMA,c.TABLE_NAME,c.COLUMN_NAME;

-- Check whether the legacy WEB schema is available to this SQL user.
SELECT s.SCHEMA_NAME AS historic_schema_visible
FROM information_schema.SCHEMATA s
WHERE s.SCHEMA_NAME='gestio';

-- If gestio exists AND the user is authorized to read it, execute
-- these *separately*, never assuming its schema is on the same server:
-- SELECT COALESCE(MAX(IDPAG),0) AS max_legacy_inscripcions
-- FROM gestio.inscripcions;
-- SELECT COALESCE(MAX(IDPAG),0) AS max_legacy_respGrups
-- FROM gestio.respGrups;
-- Check other source systems' IDPAG independently before authorizing
-- any historical import or cutover. No arbitrary gap proves all history
-- has been covered, and IDPAG must fit the target column type.
