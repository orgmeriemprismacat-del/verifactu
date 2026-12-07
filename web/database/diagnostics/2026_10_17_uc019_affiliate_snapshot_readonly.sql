-- UC019 affiliate snapshot migration pre/postflight. SELECT ONLY.
-- Run under the intended WEB DEV schema using read-only credentials.
SELECT DATABASE() AS checked_schema;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('inscripcions','curs','preu','descomptes',
                     'usoc_affiliate_enrollment_price_snapshot');
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'usoc_affiliate_enrollment_price_snapshot'
ORDER BY INDEX_NAME, SEQ_IN_INDEX;
SELECT TRIGGER_NAME, EVENT_MANIPULATION, ACTION_TIMING
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND EVENT_OBJECT_TABLE = 'usoc_affiliate_enrollment_price_snapshot';
-- Counts from the enrollment table need no new table, usable pre-migration.
SELECT USOC_PAYMENT_MODEL, TIPUS_DESC, VALID_DESC, COUNT(*) AS count_rows
FROM inscripcions WHERE TIPUS_DESC = 4
GROUP BY USOC_PAYMENT_MODEL, TIPUS_DESC, VALID_DESC;
-- Postmigration ONLY: no automated backfill or inference from current tariffs.
-- SELECT i.ID AS ID_INSC, i.IDPAG FROM inscripcions i
-- LEFT JOIN usoc_affiliate_enrollment_price_snapshot s ON s.ID_INSC = i.ID
-- WHERE i.USOC_PAYMENT_MODEL = 'AFFILIATE_DISCOUNT' AND s.ID_INSC IS NULL;
