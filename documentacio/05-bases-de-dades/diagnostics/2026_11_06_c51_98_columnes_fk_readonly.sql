-- PRISMA C51 / issue #1604: Diagnosi 19 taules (98 columnes contractuals) i FKs.
-- NOMES SELECT. No ALTER, SET, INSERT, UPDATE, DELETE, DROP ni execucio de migracions.
-- Les taules es filtren sempre per TABLE_SCHEMA='sif_dev', independentment de phpMyAdmin.
-- Font canònica: sif/src/Database/sif-baseline-check-contracts.json, 53 CHECKs, 19 taules.
WITH expected AS (
  SELECT 'course_change_economic_movement' AS TABLE_NAME, 'MOVEMENT_TYPE' AS COLUMN_NAME, 'varchar(50)' AS COLUMN_TYPE, 'NO' AS IS_NULLABLE, NULL AS COLUMN_DEFAULT, '' AS EXTRA, '' AS GENERATION_EXPRESSION, 'utf8mb4' AS CHARACTER_SET_NAME, 'utf8mb4_unicode_ci' AS COLLATION_NAME, '' AS COLUMN_COMMENT, 4 AS ORDINAL_POSITION
  UNION ALL SELECT 'course_change_economic_movement', 'AMOUNT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 5
  UNION ALL SELECT 'course_change_event', 'STATUS', 'varchar(40)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 13
  UNION ALL SELECT 'course_change_phase_event', 'PHASE', 'varchar(30)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 4
  UNION ALL SELECT 'credit_balance', 'IDEMPOTENCY_KEY', 'varchar(160)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 3
  UNION ALL SELECT 'credit_balance', 'IDEMPOTENCY_PAYLOAD_HASH', 'char(64)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 4
  UNION ALL SELECT 'discount_evidence', 'DELETED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 12
  UNION ALL SELECT 'discount_evidence', 'DELETION_PROOF_HASH', 'char(64)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 13
  UNION ALL SELECT 'discount_evidence', 'STORAGE_STATUS', 'varchar(30)', 'NO', 'LEGACY_UNVERIFIED', '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 16
  UNION ALL SELECT 'discount_evidence', 'STORED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 19
  UNION ALL SELECT 'discount_evidence', 'STORAGE_FAILED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 20
  UNION ALL SELECT 'discount_evidence', 'LAST_STORAGE_ERROR_CODE', 'varchar(80)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 21
  UNION ALL SELECT 'enrollment_cancellation_case', 'STATE', 'varchar(40)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 6
  UNION ALL SELECT 'enrollment_fund_movement', 'MOVEMENT_TYPE', 'varchar(40)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 4
  UNION ALL SELECT 'enrollment_fund_movement', 'ORDRE', 'int', 'NO', NULL, '', '', NULL, NULL, '', 5
  UNION ALL SELECT 'enrollment_fund_movement', 'UUID_PAYMENT', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 6
  UNION ALL SELECT 'enrollment_fund_movement', 'UUID_CREDIT', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 7
  UNION ALL SELECT 'enrollment_fund_movement', 'UUID_FACTURA', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 8
  UNION ALL SELECT 'enrollment_fund_movement', 'ID_FACTURA_LINIA', 'bigint', 'YES', NULL, '', '', NULL, NULL, '', 9
  UNION ALL SELECT 'enrollment_fund_movement', 'ID_INSC_ORIGEN', 'bigint', 'YES', NULL, '', '', NULL, NULL, '', 10
  UNION ALL SELECT 'enrollment_fund_movement', 'ID_INSC_DESTI', 'bigint', 'YES', NULL, '', '', NULL, NULL, '', 11
  UNION ALL SELECT 'enrollment_fund_movement', 'IMPORT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 12
  UNION ALL SELECT 'enrollment_fund_movement', 'REVERSES_UUID_MOVEMENT', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 16
  UNION ALL SELECT 'enrollment_fund_movement_provenance', 'UUID_MOVEMENT', 'char(36)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 2
  UNION ALL SELECT 'enrollment_fund_movement_provenance', 'UUID_SOURCE_MOVEMENT', 'char(36)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 3
  UNION ALL SELECT 'enrollment_fund_movement_provenance', 'RELATION_TYPE', 'varchar(20)', 'NO', 'CONSUMES', '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 4
  UNION ALL SELECT 'enrollment_fund_movement_provenance', 'ORDRE', 'int', 'NO', NULL, '', '', NULL, NULL, '', 5
  UNION ALL SELECT 'enrollment_fund_movement_provenance', 'IMPORT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 6
  UNION ALL SELECT 'novice_promotion_application', 'AMOUNT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 7
  UNION ALL SELECT 'novice_promotion_application', 'STATUS', 'varchar(30)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 9
  UNION ALL SELECT 'novice_promotion_application', 'RESERVED_AT', 'datetime', 'NO', NULL, '', '', NULL, NULL, '', 10
  UNION ALL SELECT 'novice_promotion_application', 'RESERVATION_EXPIRES_AT', 'datetime', 'NO', NULL, '', '', NULL, NULL, '', 11
  UNION ALL SELECT 'novice_promotion_application_transfer', 'UUID_TRANSFER', 'char(36)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 1
  UNION ALL SELECT 'novice_promotion_application_transfer', 'UUID_ORIGINAL_APPLICATION', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 3
  UNION ALL SELECT 'novice_promotion_application_transfer', 'UUID_DERIVED_APPLICATION', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 4
  UNION ALL SELECT 'novice_promotion_application_transfer', 'PREVIOUS_UUID_TRANSFER', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 5
  UNION ALL SELECT 'novice_promotion_application_transfer', 'FROM_UUID_OPERATION', 'char(36)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 6
  UNION ALL SELECT 'novice_promotion_application_transfer', 'TO_UUID_OPERATION', 'char(36)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 7
  UNION ALL SELECT 'novice_promotion_application_transfer', 'AMOUNT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 9
  UNION ALL SELECT 'novice_promotion_application_transfer', 'STATUS', 'varchar(30)', 'NO', 'PENDING_FISCAL_REVIEW', '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 10
  UNION ALL SELECT 'novice_promotion_application_transfer', 'CONFIRMED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 13
  UNION ALL SELECT 'novice_promotion_application_transfer', 'UUID_DESTINATION_FACTURA', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 16
  UNION ALL SELECT 'novice_promotion_application_transfer', 'FINAL_NET_AMOUNT', 'decimal(12,2)', 'YES', NULL, '', '', NULL, NULL, '', 17
  UNION ALL SELECT 'novice_promotion_application_transfer', 'ORDINARY_NET_BEFORE_PROMOTION', 'decimal(12,2)', 'YES', NULL, '', '', NULL, NULL, '', 18
  UNION ALL SELECT 'novice_promotion_application_transfer', 'APPROVAL_DECISION_ID', 'varchar(100)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 19
  UNION ALL SELECT 'novice_promotion_application_transfer', 'APPROVED_BY', 'varchar(100)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 20
  UNION ALL SELECT 'novice_promotion_application_transfer', 'APPROVED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 21
  UNION ALL SELECT 'novice_promotion_application_transfer', 'CLOSED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 22
  UNION ALL SELECT 'novice_promotion_application_transfer', 'CLOSE_REASON', 'varchar(80)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 23
  UNION ALL SELECT 'novice_promotion_code_outbox', 'STATUS', 'varchar(30)', 'NO', 'PREPARED', '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 6
  UNION ALL SELECT 'novice_promotion_code_outbox', 'ATTEMPTS', 'int', 'NO', '0', '', '', NULL, NULL, '', 7
  UNION ALL SELECT 'novice_promotion_derived_application', 'UUID_DESTINATION_FACTURA', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 5
  UNION ALL SELECT 'novice_promotion_derived_application', 'AMOUNT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 6
  UNION ALL SELECT 'novice_promotion_derived_application', 'STATUS', 'varchar(30)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 7
  UNION ALL SELECT 'novice_promotion_derived_application', 'RESERVED_AT', 'datetime', 'NO', NULL, '', '', NULL, NULL, '', 8
  UNION ALL SELECT 'novice_promotion_derived_application', 'APPLIED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 9
  UNION ALL SELECT 'novice_promotion_derived_application', 'CLOSED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 10
  UNION ALL SELECT 'novice_promotion_derived_application', 'REQUEST_FINGERPRINT', 'char(64)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 12
  UNION ALL SELECT 'novice_promotion_derived_application', 'DESTINATION_ORDINARY_NET_AMOUNT', 'decimal(12,2)', 'YES', NULL, '', '', NULL, NULL, '', 13
  UNION ALL SELECT 'novice_promotion_derived_application', 'RESERVATION_EXPIRES_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 14
  UNION ALL SELECT 'novice_promotion_derived_application', 'RELEASED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 15
  UNION ALL SELECT 'novice_promotion_derived_application', 'REASON_CODE', 'varchar(80)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 16
  UNION ALL SELECT 'novice_promotion_derived_balance', 'PARENT_UUID_DERIVED_BALANCE', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 3
  UNION ALL SELECT 'novice_promotion_derived_balance', 'SOURCE_UUID_APPLICATION', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 4
  UNION ALL SELECT 'novice_promotion_derived_balance', 'SOURCE_UUID_DERIVED_APPLICATION', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 5
  UNION ALL SELECT 'novice_promotion_derived_balance', 'SOURCE_UUID_TRANSFER', 'char(36)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 6
  UNION ALL SELECT 'novice_promotion_derived_balance', 'PROMOTIONAL_ORIGIN_AMOUNT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 10
  UNION ALL SELECT 'novice_promotion_derived_balance', 'AVAILABLE_PROMOTIONAL_AMOUNT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 11
  UNION ALL SELECT 'novice_promotion_derived_balance', 'STATUS', 'varchar(30)', 'NO', 'PENDING_FISCAL_REVIEW', '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 12
  UNION ALL SELECT 'novice_promotion_derived_balance', 'ISSUED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 13
  UNION ALL SELECT 'novice_promotion_derived_balance', 'EXPIRES_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 14
  UNION ALL SELECT 'novice_promotion_email_challenge', 'FAILED_ATTEMPTS', 'int', 'NO', '0', '', '', NULL, NULL, '', 11
  UNION ALL SELECT 'novice_promotion_grant', 'ORIGINAL_CASH_AMOUNT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 6
  UNION ALL SELECT 'novice_promotion_grant', 'AVAILABLE_AMOUNT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 7
  UNION ALL SELECT 'novice_promotion_root_refund_recovery', 'SOURCE_KIND', 'varchar(30)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 5
  UNION ALL SELECT 'novice_promotion_root_refund_recovery', 'AMOUNT', 'decimal(12,2)', 'NO', NULL, '', '', NULL, NULL, '', 8
  UNION ALL SELECT 'novice_promotion_root_refund_recovery', 'STATUS', 'varchar(30)', 'NO', 'PENDING_RECOVERY', '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 9
  UNION ALL SELECT 'novice_promotion_root_refund_recovery', 'RESOLVED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 11
  UNION ALL SELECT 'novice_promotion_root_refund_recovery', 'RESOLUTION_CODE', 'varchar(80)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 12
  UNION ALL SELECT 'novice_promotion_root_refund_recovery', 'RESOLUTION_ID', 'varchar(100)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 13
  UNION ALL SELECT 'novice_promotion_root_refund_recovery', 'RESOLVED_BY', 'varchar(100)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 14
  UNION ALL SELECT 'novice_promotion_root_refund_recovery', 'RESOLUTION_EVIDENCE_REF', 'varchar(140)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 15
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'STATUS', 'varchar(30)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 7
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'DECIDED_BY', 'varchar(100)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 11
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'DECISION_REASON', 'varchar(80)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 12
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'DECIDED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 13
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'EXECUTED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 14
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'APPROVAL_DECISION_ID', 'varchar(100)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 17
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'APPROVAL_EVIDENCE_REF', 'varchar(140)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 18
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'ORIGIN_REFUND_EVIDENCE_ID', 'varchar(140)', 'YES', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 19
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'ORIGIN_REFUND_CONFIRMED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 20
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'ORIGIN_REFUNDED_AMOUNT', 'decimal(12,2)', 'YES', NULL, '', '', NULL, NULL, '', 21
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'RECOVERY_COMPLETED_AT', 'datetime', 'YES', NULL, '', '', NULL, NULL, '', 22
  UNION ALL SELECT 'novice_promotion_root_refund_review', 'RECOVERY_SUMMARY_JSON', 'json', 'YES', NULL, '', '', NULL, NULL, '', 23
  UNION ALL SELECT 'usoc_lifecycle_execution', 'OPERATION', 'varchar(30)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 7
  UNION ALL SELECT 'usoc_lifecycle_execution', 'STATE', 'varchar(30)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 8
  UNION ALL SELECT 'usoc_validation_decision', 'DESIRED_VALID_DESC', 'tinyint', 'NO', NULL, '', '', NULL, NULL, '', 6
  UNION ALL SELECT 'usoc_validation_decision', 'STATE', 'varchar(30)', 'NO', NULL, '', '', 'utf8mb4', 'utf8mb4_unicode_ci', '', 7
),
checked AS (
  SELECT e.TABLE_NAME, e.COLUMN_NAME,
    CASE WHEN a.COLUMN_NAME IS NULL THEN 'ABSENT'
         WHEN (BINARY a.COLUMN_TYPE <=> BINARY e.COLUMN_TYPE) AND (BINARY a.IS_NULLABLE <=> BINARY e.IS_NULLABLE) AND (BINARY a.COLUMN_DEFAULT <=> BINARY e.COLUMN_DEFAULT) AND (BINARY a.EXTRA <=> BINARY e.EXTRA) AND (BINARY a.GENERATION_EXPRESSION <=> BINARY e.GENERATION_EXPRESSION) AND (BINARY a.CHARACTER_SET_NAME <=> BINARY e.CHARACTER_SET_NAME) AND (BINARY a.COLLATION_NAME <=> BINARY e.COLLATION_NAME) AND (BINARY a.COLUMN_COMMENT <=> BINARY e.COLUMN_COMMENT) AND (a.ORDINAL_POSITION <=> e.ORDINAL_POSITION) THEN 'EXACTE'
         ELSE 'DIFERENT' END AS ESTAT,
    CASE WHEN a.COLUMN_NAME IS NULL THEN 'COLUMNA_NO_TROBADA'
         ELSE CONCAT_WS(',',
         IF(NOT (BINARY a.COLUMN_TYPE <=> BINARY e.COLUMN_TYPE), 'COLUMN_TYPE', NULL),
        IF(NOT (BINARY a.IS_NULLABLE <=> BINARY e.IS_NULLABLE), 'IS_NULLABLE', NULL),
        IF(NOT (BINARY a.COLUMN_DEFAULT <=> BINARY e.COLUMN_DEFAULT), 'COLUMN_DEFAULT', NULL),
        IF(NOT (BINARY a.EXTRA <=> BINARY e.EXTRA), 'EXTRA', NULL),
        IF(NOT (BINARY a.GENERATION_EXPRESSION <=> BINARY e.GENERATION_EXPRESSION), 'GENERATION_EXPRESSION', NULL),
        IF(NOT (BINARY a.CHARACTER_SET_NAME <=> BINARY e.CHARACTER_SET_NAME), 'CHARACTER_SET_NAME', NULL),
        IF(NOT (BINARY a.COLLATION_NAME <=> BINARY e.COLLATION_NAME), 'COLLATION_NAME', NULL),
        IF(NOT (BINARY a.COLUMN_COMMENT <=> BINARY e.COLUMN_COMMENT), 'COLUMN_COMMENT', NULL),
        IF(NOT (a.ORDINAL_POSITION <=> e.ORDINAL_POSITION), 'ORDINAL_POSITION', NULL)
         ) END AS CAMPS_DIFERENTS
  FROM expected e
  LEFT JOIN information_schema.COLUMNS a
    ON a.TABLE_SCHEMA='sif_dev'
   AND BINARY a.TABLE_NAME=BINARY e.TABLE_NAME
   AND BINARY a.COLUMN_NAME=BINARY e.COLUMN_NAME
),
fk_check AS (
  SELECT f.TABLE_NAME, f.COLUMN_NAME, f.REFERENCED_TABLE_NAME, f.REFERENCED_COLUMN_NAME,
    c.CHARACTER_SET_NAME AS CHILD_CHARSET, c.COLLATION_NAME AS CHILD_COLLATION,
    p.CHARACTER_SET_NAME AS PARENT_CHARSET, p.COLLATION_NAME AS PARENT_COLLATION
  FROM information_schema.KEY_COLUMN_USAGE f
  INNER JOIN information_schema.COLUMNS c
    ON c.TABLE_SCHEMA=f.TABLE_SCHEMA
   AND c.TABLE_NAME=f.TABLE_NAME AND c.COLUMN_NAME=f.COLUMN_NAME
  INNER JOIN information_schema.COLUMNS p
    ON p.TABLE_SCHEMA=f.REFERENCED_TABLE_SCHEMA
   AND p.TABLE_NAME=f.REFERENCED_TABLE_NAME AND p.COLUMN_NAME=f.REFERENCED_COLUMN_NAME
  WHERE f.TABLE_SCHEMA='sif_dev'
    AND f.REFERENCED_TABLE_SCHEMA='sif_dev'
    AND (f.TABLE_NAME IN ('course_change_economic_movement', 'course_change_event', 'course_change_phase_event', 'credit_balance', 'discount_evidence', 'enrollment_cancellation_case', 'enrollment_fund_movement', 'enrollment_fund_movement_provenance', 'novice_promotion_application', 'novice_promotion_application_transfer', 'novice_promotion_code_outbox', 'novice_promotion_derived_application', 'novice_promotion_derived_balance', 'novice_promotion_email_challenge', 'novice_promotion_grant', 'novice_promotion_root_refund_recovery', 'novice_promotion_root_refund_review', 'usoc_lifecycle_execution', 'usoc_validation_decision') OR f.REFERENCED_TABLE_NAME IN ('course_change_economic_movement', 'course_change_event', 'course_change_phase_event', 'credit_balance', 'discount_evidence', 'enrollment_cancellation_case', 'enrollment_fund_movement', 'enrollment_fund_movement_provenance', 'novice_promotion_application', 'novice_promotion_application_transfer', 'novice_promotion_code_outbox', 'novice_promotion_derived_application', 'novice_promotion_derived_balance', 'novice_promotion_email_challenge', 'novice_promotion_grant', 'novice_promotion_root_refund_recovery', 'novice_promotion_root_refund_review', 'usoc_lifecycle_execution', 'usoc_validation_decision'))
)
SELECT 'RESUM_COLUMNES' AS TIPUS, '-' AS TAULA, '-' AS COLUMNA,
 CONCAT('Comparades=', COUNT(*),
        '; exactes=', COALESCE(SUM(ESTAT='EXACTE'),0),
        '; diferents=', COALESCE(SUM(ESTAT='DIFERENT'),0),
        '; absents=', COALESCE(SUM(ESTAT='ABSENT'),0)) AS RESULTAT
FROM checked
UNION ALL
SELECT 'DEFAULT_BD', '-', '-',
 COALESCE((SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA
           WHERE SCHEMA_NAME='sif_dev'), 'NO_VISIBLE')
UNION ALL
SELECT 'RESUM_FK', '-', '-',
 CONCAT('FK observades=', COUNT(*),
        '; FK text amb col.lacio o charset diferent=',
        COALESCE(SUM(
         CHILD_CHARSET IS NOT NULL AND
         (NOT (BINARY CHILD_CHARSET <=> BINARY PARENT_CHARSET)
           OR NOT (BINARY CHILD_COLLATION <=> BINARY PARENT_COLLATION))
        ),0))
FROM fk_check
UNION ALL
SELECT 'DIFERENCIA_COLUMNA', TABLE_NAME, COLUMN_NAME, CAMPS_DIFERENTS
FROM checked
WHERE ESTAT <> 'EXACTE'
ORDER BY TIPUS, TAULA, COLUMNA;
