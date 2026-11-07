-- C51 / issue #1604: comparar exactament 19 perfils fisics de taula amb el manifest canonic.
-- NOMES SELECT a information_schema. No DDL, DML ni lectura de files de negoci.
-- Filtre explícit TABLE_SCHEMA='sif_dev' independent de la BD seleccionada a phpMyAdmin.
-- Font del contracte: sif/src/Database/sif-baseline-check-contracts.json (PR #1606).
WITH expected AS (
    SELECT 'course_change_economic_movement' AS TABLE_NAME, 'BASE TABLE' AS EXPECTED_TYPE, 'InnoDB' AS EXPECTED_ENGINE, 'utf8mb4_0900_ai_ci' AS EXPECTED_COLLATION, '' AS EXPECTED_OPTIONS, '' AS EXPECTED_COMMENT
    UNION ALL SELECT 'course_change_event', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'course_change_phase_event', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'credit_balance', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'discount_evidence', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'enrollment_cancellation_case', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'enrollment_fund_movement', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'enrollment_fund_movement_provenance', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'novice_promotion_application', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'novice_promotion_application_transfer', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'novice_promotion_code_outbox', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'novice_promotion_derived_application', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'novice_promotion_derived_balance', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'novice_promotion_email_challenge', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'novice_promotion_grant', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'novice_promotion_root_refund_recovery', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'novice_promotion_root_refund_review', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'usoc_lifecycle_execution', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
    UNION ALL SELECT 'usoc_validation_decision', 'BASE TABLE', 'InnoDB', 'utf8mb4_0900_ai_ci', '', ''
)
SELECT e.TABLE_NAME,
  CASE
    WHEN a.TABLE_NAME IS NULL THEN 'MISSING'
    WHEN BINARY a.TABLE_TYPE <> BINARY e.EXPECTED_TYPE THEN 'TABLE_TYPE_DIFFERENT'
    WHEN BINARY a.ENGINE <> BINARY e.EXPECTED_ENGINE THEN 'ENGINE_DIFFERENT'
    WHEN BINARY a.TABLE_COLLATION <> BINARY e.EXPECTED_COLLATION THEN 'TABLE_COLLATION_DIFFERENT'
    WHEN BINARY a.CREATE_OPTIONS <> BINARY e.EXPECTED_OPTIONS THEN 'CREATE_OPTIONS_DIFFERENT'
    WHEN BINARY a.TABLE_COMMENT <> BINARY e.EXPECTED_COMMENT THEN 'TABLE_COMMENT_DIFFERENT'
    ELSE 'EXACT_MATCH'
  END AS RESULTAT,
  e.EXPECTED_TYPE AS ESPERAT_TIPUS, a.TABLE_TYPE AS REAL_TIPUS,
  e.EXPECTED_ENGINE AS ESPERAT_MOTOR, a.ENGINE AS REAL_MOTOR,
  e.EXPECTED_COLLATION AS ESPERAT_COLLATION, a.TABLE_COLLATION AS REAL_COLLATION,
  e.EXPECTED_OPTIONS AS ESPERAT_CREATE_OPTIONS, a.CREATE_OPTIONS AS REAL_CREATE_OPTIONS,
  e.EXPECTED_COMMENT AS ESPERAT_COMMENT, a.TABLE_COMMENT AS REAL_COMMENT
FROM expected e
LEFT JOIN information_schema.TABLES a
  ON a.TABLE_SCHEMA='sif_dev' AND a.TABLE_NAME=e.TABLE_NAME
ORDER BY (RESULTAT = 'EXACT_MATCH'), e.TABLE_NAME;
