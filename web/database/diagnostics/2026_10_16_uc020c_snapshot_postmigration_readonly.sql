-- UC-020c. ONLY AFTER explicitly authorised schema deployment on the
-- intended WEB database. READ ONLY: no writes, ALTER, migrations or PII.
-- Confirm DATABASE() matches web_dev/web_pre or an expressly approved WEB DB.
SELECT DATABASE() AS checked_web_database,
       @@session.transaction_isolation AS transaction_isolation,
       @@session.time_zone AS session_time_zone;

-- Aggregate integrity by the ORIGINAL enrollment, not mutable curs/preu.
SELECT COUNT(*) AS temporal_snapshots,
       SUM(CASE WHEN i.ID IS NULL THEN 1 ELSE 0 END)
           AS missing_inscription,
       SUM(CASE WHEN i.ID IS NOT NULL
                 AND (i.IDPAG <> s.IDPAG
                      OR i.TIPUS_DESC <> s.TIPUS
                      OR i.CURS <> s.ENROLLMENT_COURSE_CODE
                      OR i.MES <> s.ENROLLMENT_EDITION
                      OR i.A_PAGAR <> s.NET_AMOUNT)
                THEN 1 ELSE 0 END) AS inconsistent_enrollment,
       SUM(CASE WHEN s.BASE_AMOUNT <= s.NET_AMOUNT
                      OR s.NET_AMOUNT <= 0
                      OR s.DISCOUNT_AMOUNT <> s.BASE_AMOUNT - s.NET_AMOUNT
                THEN 1 ELSE 0 END) AS inconsistent_money,
       SUM(CASE WHEN s.TIPUS < 11 OR s.TIPUS > 99
                      OR s.ENROLLMENT_COURSE_CODE = ''
                      OR s.ENROLLMENT_HOURS = ''
                      OR s.ENROLLMENT_EDITION = ''
                      OR (s.CURS_SCOPE <> 'TOTS'
                          AND s.CURS_SCOPE <> s.ENROLLMENT_COURSE_CODE
                          AND s.CURS_SCOPE <> s.ENROLLMENT_HOURS)
                      OR (s.MES_SCOPE <> 'TOTS'
                          AND s.MES_SCOPE <> s.ENROLLMENT_EDITION)
                THEN 1 ELSE 0 END) AS inconsistent_scope,
       SUM(CASE WHEN s.RULE_EVALUATED_AT_EPOCH < s.RULE_VALID_FROM_EPOCH
                      OR (s.RULE_VALID_TO_EPOCH IS NOT NULL
                          AND (s.RULE_VALID_TO_EPOCH < s.RULE_VALID_FROM_EPOCH
                               OR s.RULE_EVALUATED_AT_EPOCH > s.RULE_VALID_TO_EPOCH))
                THEN 1 ELSE 0 END) AS inconsistent_window
FROM course_enrollment_temporal_snapshot AS s
LEFT JOIN inscripcions AS i ON i.ID = s.ID_INSC;

-- Check whether the precise snapshot PK has been retained after migration.
-- Expected: exactly one PRIMARY column ID_INSC, no extra columns.
SELECT COUNT(*) AS temporal_primary_columns,
       COALESCE(SUM(CASE WHEN COLUMN_NAME = 'ID_INSC'
                          AND SEQ_IN_INDEX = 1 AND NON_UNIQUE = 0
                          THEN 1 ELSE 0 END), 0) AS exact_enrollment_primary_key
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'course_enrollment_temporal_snapshot'
  AND INDEX_NAME = 'PRIMARY';

-- Confirm engine suitability without reading student or monetary rows.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('preu','descomptes','inscripcions',
                     'course_enrollment_temporal_snapshot');

-- This SQL does not recompute the canonical PHP JSON fingerprint. Its
-- verification is owned by TemporalCourseSnapshotPolicy before SIF issuance.
-- Do not silently repair a mismatch or relink IDPAG without a reviewed case.
