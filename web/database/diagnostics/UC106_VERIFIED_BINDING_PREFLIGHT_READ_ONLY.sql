-- UC-106 explicit Moodle↔WEB enrollment binding: SELECT-only preflight.
-- Use separately on each authorized WEB schema after approval/migration.
-- Does not disclose DNI, names, emails, usernames or enrollment identifiers.
-- Section A may run even before the additive table exists.

SELECT DATABASE() AS current_web_schema, VERSION() AS mysql_version;

SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('inscripcions', 'uc106_campus_enrollment_binding')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('inscripcions', 'uc106_campus_enrollment_binding')
  AND COLUMN_NAME IN ('ID','IDPAG','USUARI',
                      'ENROLLMENT_ID','IDPAG_SNAPSHOT','WEB_OWNER_SNAPSHOT',
                      'MOODLE_ORIGIN','MOODLE_USER_ID','STATUS',
                      'VERIFICATION_REF_SHA256','VERIFIED_AT','REVOKED_AT')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME, NON_UNIQUE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('inscripcions', 'uc106_campus_enrollment_binding')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

-- Section B: ONLY once the approved binding table physically exists.
-- Aggregate counts; no student row values or binding IDs returned.
SELECT STATUS, COUNT(*) AS binding_count
FROM uc106_campus_enrollment_binding
GROUP BY STATUS
ORDER BY STATUS;

SELECT
  COUNT(*) AS verified_bindings,
  SUM(CASE WHEN i.ID IS NULL THEN 1 ELSE 0 END) AS missing_enrollment,
  SUM(CASE WHEN i.ID IS NOT NULL AND
                 (b.IDPAG_SNAPSHOT <> i.IDPAG
                   OR NOT (BINARY b.WEB_OWNER_SNAPSHOT =
                            BINARY CAST(i.USUARI AS CHAR)))
           THEN 1 ELSE 0 END) AS stale_snapshot,
  SUM(CASE WHEN b.REVOKED_AT IS NOT NULL THEN 1 ELSE 0 END) AS revoked_with_verified_status
FROM uc106_campus_enrollment_binding b
LEFT JOIN inscripcions i ON i.ID=b.ENROLLMENT_ID
WHERE b.STATUS='VERIFIED';
