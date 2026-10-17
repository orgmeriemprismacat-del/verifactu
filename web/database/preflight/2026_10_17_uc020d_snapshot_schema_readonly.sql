-- UC-020d · SELECT-ONLY diagnostics of the WEB promotional pricing snapshot.
-- Prepared, NOT EXECUTED. No student identifiers, coupon values or amounts
-- are selected. Does not change DDL/DML, flags, isolation or hosting.
-- Run only with explicit environment permission, on the selected WEB DB.
-- This is not equivalent to a permissioned INSERT nor concurrency testing.
--
-- 1. Table must exist and be InnoDB.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'course_enrollment_pricing_snapshot';

-- 2. All ten columns used by the canonical INSERT must exist.
-- Column types and nullability must match the approved migration, but
-- nothing in these metadata queries authorizes running that migration.
SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE,
       CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'course_enrollment_pricing_snapshot'
  AND COLUMN_NAME IN (
    'ID_INSC', 'IDPAG', 'BASE_AMOUNT', 'DISCOUNT_AMOUNT', 'NET_AMOUNT',
    'DISCOUNT_KIND', 'DISCOUNT_CODE', 'DISCOUNT_MODE', 'DISCOUNT_PCT',
    'PROMOTION_REF_ID'
  )
ORDER BY ORDINAL_POSITION;

-- 3. Count must be ten; this reports only aggregate schema metadata.
SELECT COUNT(*) AS insert_columns_present
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'course_enrollment_pricing_snapshot'
  AND COLUMN_NAME IN (
    'ID_INSC', 'IDPAG', 'BASE_AMOUNT', 'DISCOUNT_AMOUNT', 'NET_AMOUNT',
    'DISCOUNT_KIND', 'DISCOUNT_CODE', 'DISCOUNT_MODE', 'DISCOUNT_PCT',
    'PROMOTION_REF_ID'
  );

-- 4. Check PRIMARY KEY exactly (ID_INSC) and other indexes; a zero-row
-- runtime SELECT cannot establish the uniqueness requirement by itself.
SELECT INDEX_NAME, MIN(NON_UNIQUE) AS non_unique,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS key_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'course_enrollment_pricing_snapshot'
GROUP BY INDEX_NAME
ORDER BY INDEX_NAME;

-- 5. Check constraint metadata (exact monetary net/kind/mode invariants).
SELECT tc.CONSTRAINT_NAME, cc.CHECK_CLAUSE
FROM information_schema.TABLE_CONSTRAINTS AS tc
JOIN information_schema.CHECK_CONSTRAINTS AS cc
  ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
 AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
WHERE tc.TABLE_SCHEMA = DATABASE()
  AND tc.TABLE_NAME = 'course_enrollment_pricing_snapshot'
  AND tc.CONSTRAINT_TYPE = 'CHECK'
ORDER BY tc.CONSTRAINT_NAME;
