-- UC-1764 · Diagnostic READ-ONLY for the three tables already created in sif_dev.
-- Safe to run from ANY database in phpMyAdmin, including information_schema.
-- Queries explicitly inspect 'sif_dev'; they do not rely on DATABASE().
-- First result shows current phpMyAdmin context versus the target checked.
-- Expected: missing-column query returns 0 rows, table summary 3 rows.
-- If the MySQL account cannot inspect sif_dev, use an authorized account.
SELECT DATABASE() AS phpmyadmin_current_context, 'sif_dev' AS schema_checked;

WITH expected AS (
  SELECT 'payment_access_contact' AS table_name, 'UUID_AUTHORIZATION' AS column_name UNION ALL
  SELECT 'payment_access_contact', 'SOURCE_TYPE' UNION ALL
  SELECT 'payment_access_contact', 'ID_INSC' UNION ALL
  SELECT 'payment_access_contact', 'IDPAG' UNION ALL
  SELECT 'payment_access_contact', 'PAYER_NAME' UNION ALL
  SELECT 'payment_access_contact', 'PAYER_EMAIL' UNION ALL
  SELECT 'payment_access_contact', 'EMAIL_SHA256' UNION ALL
  SELECT 'payment_access_contact', 'AUTHORIZED_BY' UNION ALL
  SELECT 'payment_access_contact', 'CHANGE_REASON' UNION ALL
  SELECT 'payment_access_contact', 'STATUS' UNION ALL
  SELECT 'payment_access_contact', 'CREATED_AT' UNION ALL
  SELECT 'payment_access_contact', 'REVOKED_AT' UNION ALL
  SELECT 'payment_access_contact', 'REVOKED_BY' UNION ALL
  SELECT 'payment_access_contact', 'ACTIVE_ID_INSC' UNION ALL
  SELECT 'payment_access_challenge', 'UUID_CHALLENGE' UNION ALL
  SELECT 'payment_access_challenge', 'SOURCE_TYPE' UNION ALL
  SELECT 'payment_access_challenge', 'ID_INSC' UNION ALL
  SELECT 'payment_access_challenge', 'IDPAG' UNION ALL
  SELECT 'payment_access_challenge', 'UUID_AUTHORIZATION' UNION ALL
  SELECT 'payment_access_challenge', 'RECIPIENT_NAME' UNION ALL
  SELECT 'payment_access_challenge', 'RECIPIENT_EMAIL_SNAPSHOT' UNION ALL
  SELECT 'payment_access_challenge', 'RECIPIENT_SHA256' UNION ALL
  SELECT 'payment_access_challenge', 'SESSION_BINDING_HASH' UNION ALL
  SELECT 'payment_access_challenge', 'OTP_HASH' UNION ALL
  SELECT 'payment_access_challenge', 'STATUS' UNION ALL
  SELECT 'payment_access_challenge', 'FAILED_ATTEMPTS' UNION ALL
  SELECT 'payment_access_challenge', 'CREATED_AT' UNION ALL
  SELECT 'payment_access_challenge', 'EXPIRES_AT' UNION ALL
  SELECT 'payment_access_challenge', 'SMTP_ATTEMPTED_AT' UNION ALL
  SELECT 'payment_access_challenge', 'SMTP_DESTINATION_EMAIL' UNION ALL
  SELECT 'payment_access_challenge', 'SMTP_ACCEPTED_AT' UNION ALL
  SELECT 'payment_access_challenge', 'PROVIDER_REF' UNION ALL
  SELECT 'payment_access_challenge', 'ERROR_CODE' UNION ALL
  SELECT 'payment_access_challenge', 'VERIFIED_AT' UNION ALL
  SELECT 'payment_access_challenge', 'INVALIDATED_AT' UNION ALL
  SELECT 'payment_access_audit', 'ID' UNION ALL
  SELECT 'payment_access_audit', 'EVENT_CODE' UNION ALL
  SELECT 'payment_access_audit', 'SOURCE_TYPE' UNION ALL
  SELECT 'payment_access_audit', 'ID_INSC' UNION ALL
  SELECT 'payment_access_audit', 'IDPAG' UNION ALL
  SELECT 'payment_access_audit', 'UUID_AUTHORIZATION' UNION ALL
  SELECT 'payment_access_audit', 'UUID_CHALLENGE' UNION ALL
  SELECT 'payment_access_audit', 'ACTOR_TYPE' UNION ALL
  SELECT 'payment_access_audit', 'ACTOR_ID' UNION ALL
  SELECT 'payment_access_audit', 'RECIPIENT_SHA256' UNION ALL
  SELECT 'payment_access_audit', 'CREATED_AT'
)
SELECT expected.table_name, expected.column_name AS missing_column
FROM expected LEFT JOIN information_schema.COLUMNS c
ON c.TABLE_SCHEMA = 'sif_dev'
AND c.TABLE_NAME = expected.table_name AND c.COLUMN_NAME = expected.column_name
WHERE c.COLUMN_NAME IS NULL
ORDER BY expected.table_name, expected.column_name;

SELECT t.TABLE_NAME, COUNT(c.COLUMN_NAME) AS columns_present,
       t.ENGINE, t.TABLE_COLLATION
FROM information_schema.TABLES t
JOIN information_schema.COLUMNS c
  ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
WHERE t.TABLE_SCHEMA = 'sif_dev'
  AND t.TABLE_NAME IN ('payment_access_contact','payment_access_challenge','payment_access_audit')
GROUP BY t.TABLE_NAME, t.ENGINE, t.TABLE_COLLATION;

-- Essential unique constraint for one active payer per course.
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = 'sif_dev'
  AND TABLE_NAME IN ('payment_access_contact','payment_access_challenge','payment_access_audit')
GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE
ORDER BY TABLE_NAME, INDEX_NAME;
