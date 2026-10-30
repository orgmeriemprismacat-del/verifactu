-- SELECT-only latest-producer baseline CHECK diagnostics; no data mutation.
-- Select the intended SIF copy in phpMyAdmin; this file does not select a database.
-- Requires the19 canonical target tables and98 referenced columns; absence is REVIEW.
-- Returns only table/check/count. NULL follows native MySQL CHECK semantics.
-- Manifest SHA256: 9edfd317f49d57bd01a5cf869fe9132848b19336f009d1e90edd01c6602ec722

SELECT 'course_change_economic_movement' AS TABLE_NAME, 'chk_course_change_economic_amount' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `course_change_economic_movement` WHERE NOT (AMOUNT >= 0)
UNION ALL
SELECT 'course_change_economic_movement' AS TABLE_NAME, 'chk_course_change_economic_type' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `course_change_economic_movement` WHERE NOT (MOVEMENT_TYPE IN (
            'REALLOCATE_COLLECTED_FUNDS',
            'RECEIVABLE',
            'APPLY_CREDIT',
            'REFUND_EXCESS',
            'CREATE_CREDIT_EXCESS',
            'NO_MOVEMENT'
        ))
UNION ALL
SELECT 'course_change_event' AS TABLE_NAME, 'chk_course_change_status' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `course_change_event` WHERE NOT (STATUS IN (
            'FISCAL_PENDING',
            'ECONOMIC_PENDING',
            'ACADEMIC_PENDING',
            'COMMUNICATION_PENDING',
            'COMPLETED',
            'FAILED_REQUIRES_REVIEW'
        ))
UNION ALL
SELECT 'course_change_phase_event' AS TABLE_NAME, 'chk_course_change_phase' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `course_change_phase_event` WHERE NOT (PHASE IN (
            'CONFIRMATION',
            'EVENT',
            'ECONOMIC',
            'FISCAL',
            'ACADEMIC',
            'COMMUNICATIONS'
        ))
UNION ALL
SELECT 'credit_balance' AS TABLE_NAME, 'chk_credit_balance_idempotency_pair' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `credit_balance` WHERE NOT ((IDEMPOTENCY_KEY IS NULL AND IDEMPOTENCY_PAYLOAD_HASH IS NULL)
        OR
        (IDEMPOTENCY_KEY IS NOT NULL AND IDEMPOTENCY_PAYLOAD_HASH IS NOT NULL))
UNION ALL
SELECT 'discount_evidence' AS TABLE_NAME, 'chk_discount_evidence_storage_dates' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `discount_evidence` WHERE NOT ((STORAGE_STATUS = 'PREPARED'
            AND STORED_AT IS NULL AND DELETED_AT IS NULL)
        OR (STORAGE_STATUS = 'READY'
            AND STORED_AT IS NOT NULL AND DELETED_AT IS NULL)
        OR (STORAGE_STATUS = 'FAILED'
            AND STORED_AT IS NULL
            AND STORAGE_FAILED_AT IS NOT NULL
            AND LAST_STORAGE_ERROR_CODE IS NOT NULL)
        OR (STORAGE_STATUS = 'DELETED'
            AND DELETED_AT IS NOT NULL
            AND DELETION_PROOF_HASH IS NOT NULL)
        OR STORAGE_STATUS = 'LEGACY_UNVERIFIED')
UNION ALL
SELECT 'discount_evidence' AS TABLE_NAME, 'chk_discount_evidence_storage_status' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `discount_evidence` WHERE NOT (STORAGE_STATUS IN (
            'LEGACY_UNVERIFIED',
            'PREPARED',
            'READY',
            'FAILED',
            'DELETED'
        ))
UNION ALL
SELECT 'enrollment_cancellation_case' AS TABLE_NAME, 'chk_cancellation_case_state' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `enrollment_cancellation_case` WHERE NOT (STATE IN (
            'ADMIN_REGISTERED',
            'DECISION_REQUIRED',
            'ECONOMIC_FISCAL_APPLIED',
            'ACADEMIC_APPLIED',
            'ACADEMIC_REVIEW_REQUIRED',
            'COMMUNICATION_QUEUED',
            'COMPLETED',
            'REVIEW_REQUIRED'
        ))
UNION ALL
SELECT 'enrollment_fund_movement' AS TABLE_NAME, 'chk_enrollment_fund_amount' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `enrollment_fund_movement` WHERE NOT (IMPORT > 0)
UNION ALL
SELECT 'enrollment_fund_movement' AS TABLE_NAME, 'chk_enrollment_fund_order' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `enrollment_fund_movement` WHERE NOT (ORDRE > 0)
UNION ALL
SELECT 'enrollment_fund_movement' AS TABLE_NAME, 'chk_enrollment_fund_parties' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `enrollment_fund_movement` WHERE NOT ((MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
            AND ID_INSC_ORIGEN IS NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND UUID_PAYMENT IS NOT NULL
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'COMPENSATION_ALLOCATION'
            AND ID_INSC_ORIGEN IS NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND UUID_PAYMENT IS NOT NULL
            AND (
                UUID_CREDIT IS NULL
                OR (
                    UUID_CREDIT IS NOT NULL
                    AND UUID_FACTURA IS NOT NULL
                    AND ID_FACTURA_LINIA IS NOT NULL
                )
            ))
        OR
        (MOVEMENT_TYPE = 'INTERNAL_TRANSFER'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND ID_INSC_ORIGEN <> ID_INSC_DESTI
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'REFUND_EXIT'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_PAYMENT IS NOT NULL
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'CREDIT_CREATE'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_CREDIT IS NOT NULL)
        OR
        (MOVEMENT_TYPE = 'NON_RETURN_EXIT'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_PAYMENT IS NULL
            AND UUID_CREDIT IS NULL
            AND UUID_FACTURA IS NULL
            AND ID_FACTURA_LINIA IS NULL)
        OR
        (MOVEMENT_TYPE = 'REVERSAL'
            AND REVERSES_UUID_MOVEMENT IS NOT NULL))
UNION ALL
SELECT 'enrollment_fund_movement' AS TABLE_NAME, 'chk_enrollment_fund_type' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `enrollment_fund_movement` WHERE NOT (MOVEMENT_TYPE IN (
            'EXTERNAL_ALLOCATION',
            'INTERNAL_TRANSFER',
            'REVERSAL',
            'COMPENSATION_ALLOCATION',
            'REFUND_EXIT',
            'CREDIT_CREATE',
            'NON_RETURN_EXIT'
        ))
UNION ALL
SELECT 'enrollment_fund_movement_provenance' AS TABLE_NAME, 'chk_fund_provenance_amount' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `enrollment_fund_movement_provenance` WHERE NOT (IMPORT > 0)
UNION ALL
SELECT 'enrollment_fund_movement_provenance' AS TABLE_NAME, 'chk_fund_provenance_not_self' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `enrollment_fund_movement_provenance` WHERE NOT (UUID_MOVEMENT <> UUID_SOURCE_MOVEMENT)
UNION ALL
SELECT 'enrollment_fund_movement_provenance' AS TABLE_NAME, 'chk_fund_provenance_order' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `enrollment_fund_movement_provenance` WHERE NOT (ORDRE > 0)
UNION ALL
SELECT 'enrollment_fund_movement_provenance' AS TABLE_NAME, 'chk_fund_provenance_type' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `enrollment_fund_movement_provenance` WHERE NOT (RELATION_TYPE IN ('CONSUMES'))
UNION ALL
SELECT 'novice_promotion_application' AS TABLE_NAME, 'chk_novice_application_positive' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_application` WHERE NOT (AMOUNT > 0)
UNION ALL
SELECT 'novice_promotion_application' AS TABLE_NAME, 'chk_novice_application_reservation_dates' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_application` WHERE NOT (RESERVATION_EXPIRES_AT > RESERVED_AT)
UNION ALL
SELECT 'novice_promotion_application' AS TABLE_NAME, 'chk_novice_application_status' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_application` WHERE NOT (STATUS IN ('RESERVED','APPLIED','RELEASED','REVERSED'))
UNION ALL
SELECT 'novice_promotion_application_transfer' AS TABLE_NAME, 'chk_novice_transfer_amount' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_application_transfer` WHERE NOT (AMOUNT > 0)
UNION ALL
SELECT 'novice_promotion_application_transfer' AS TABLE_NAME, 'chk_novice_transfer_closed_state' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_application_transfer` WHERE NOT ((STATUS = 'CANCELLED' AND CLOSED_AT IS NOT NULL AND CLOSE_REASON IS NOT NULL)
        OR STATUS <> 'CANCELLED')
UNION ALL
SELECT 'novice_promotion_application_transfer' AS TABLE_NAME, 'chk_novice_transfer_confirmation_evidence' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_application_transfer` WHERE NOT ((STATUS <> 'CONFIRMED')
        OR (CONFIRMED_AT IS NOT NULL
            AND UUID_DESTINATION_FACTURA IS NOT NULL
            AND FINAL_NET_AMOUNT IS NOT NULL AND FINAL_NET_AMOUNT >= 0
            AND ORDINARY_NET_BEFORE_PROMOTION IS NOT NULL
            AND ORDINARY_NET_BEFORE_PROMOTION >= AMOUNT
            AND FINAL_NET_AMOUNT = ORDINARY_NET_BEFORE_PROMOTION - AMOUNT
            AND APPROVAL_DECISION_ID IS NOT NULL
            AND APPROVED_BY IS NOT NULL AND APPROVED_AT IS NOT NULL))
UNION ALL
SELECT 'novice_promotion_application_transfer' AS TABLE_NAME, 'chk_novice_transfer_different_dest' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_application_transfer` WHERE NOT (FROM_UUID_OPERATION <> TO_UUID_OPERATION)
UNION ALL
SELECT 'novice_promotion_application_transfer' AS TABLE_NAME, 'chk_novice_transfer_source' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_application_transfer` WHERE NOT ((PREVIOUS_UUID_TRANSFER IS NULL AND (
            (UUID_ORIGINAL_APPLICATION IS NOT NULL AND UUID_DERIVED_APPLICATION IS NULL)
            OR (UUID_ORIGINAL_APPLICATION IS NULL AND UUID_DERIVED_APPLICATION IS NOT NULL)
        ))
        OR (PREVIOUS_UUID_TRANSFER IS NOT NULL
            AND PREVIOUS_UUID_TRANSFER <> UUID_TRANSFER
            AND UUID_ORIGINAL_APPLICATION IS NULL AND UUID_DERIVED_APPLICATION IS NULL))
UNION ALL
SELECT 'novice_promotion_application_transfer' AS TABLE_NAME, 'chk_novice_transfer_status' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_application_transfer` WHERE NOT (STATUS IN ('PENDING_FISCAL_REVIEW','CONFIRMED','CANCELLED'))
UNION ALL
SELECT 'novice_promotion_code_outbox' AS TABLE_NAME, 'chk_novice_code_attempts' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_code_outbox` WHERE NOT (ATTEMPTS >= 0)
UNION ALL
SELECT 'novice_promotion_code_outbox' AS TABLE_NAME, 'chk_novice_code_status' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_code_outbox` WHERE NOT (STATUS IN ('PREPARED', 'SENDING', 'SENT', 'FAILED'))
UNION ALL
SELECT 'novice_promotion_derived_application' AS TABLE_NAME, 'chk_novice_derived_application_amount' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_application` WHERE NOT (AMOUNT > 0)
UNION ALL
SELECT 'novice_promotion_derived_application' AS TABLE_NAME, 'chk_novice_derived_application_applied' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_application` WHERE NOT ((STATUS = 'APPLIED'
            AND UUID_DESTINATION_FACTURA IS NOT NULL
            AND APPLIED_AT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT >= AMOUNT)
        OR STATUS <> 'APPLIED')
UNION ALL
SELECT 'novice_promotion_derived_application' AS TABLE_NAME, 'chk_novice_derived_application_converted' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_application` WHERE NOT ((STATUS = 'CONVERTED_TO_DERIVED'
            AND CLOSED_AT IS NOT NULL
            AND REASON_CODE = 'CONVERTED_TO_DERIVED')
        OR STATUS <> 'CONVERTED_TO_DERIVED')
UNION ALL
SELECT 'novice_promotion_derived_application' AS TABLE_NAME, 'chk_novice_derived_application_released' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_application` WHERE NOT ((STATUS = 'RELEASED' AND RELEASED_AT IS NOT NULL AND REASON_CODE IS NOT NULL)
        OR STATUS <> 'RELEASED')
UNION ALL
SELECT 'novice_promotion_derived_application' AS TABLE_NAME, 'chk_novice_derived_application_reservation' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_application` WHERE NOT ((STATUS = 'RESERVED'
            AND REQUEST_FINGERPRINT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT >= AMOUNT
            AND RESERVATION_EXPIRES_AT IS NOT NULL
            AND RESERVATION_EXPIRES_AT > RESERVED_AT
            AND APPLIED_AT IS NULL AND RELEASED_AT IS NULL)
        OR STATUS <> 'RESERVED')
UNION ALL
SELECT 'novice_promotion_derived_application' AS TABLE_NAME, 'chk_novice_derived_application_status' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_application` WHERE NOT (STATUS IN ('RESERVED','APPLIED','TRANSFERRED','CONVERTED_TO_DERIVED',
                   'RELEASED','CANCELLED'))
UNION ALL
SELECT 'novice_promotion_derived_application' AS TABLE_NAME, 'chk_novice_derived_application_transferred' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_application` WHERE NOT ((STATUS = 'TRANSFERRED'
            AND CLOSED_AT IS NOT NULL
            AND REASON_CODE = 'TRANSFERRED_TO_COURSE')
        OR STATUS <> 'TRANSFERRED')
UNION ALL
SELECT 'novice_promotion_derived_balance' AS TABLE_NAME, 'chk_novice_derived_amounts' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_balance` WHERE NOT (PROMOTIONAL_ORIGIN_AMOUNT > 0
        AND AVAILABLE_PROMOTIONAL_AMOUNT >= 0
        AND AVAILABLE_PROMOTIONAL_AMOUNT <= PROMOTIONAL_ORIGIN_AMOUNT)
UNION ALL
SELECT 'novice_promotion_derived_balance' AS TABLE_NAME, 'chk_novice_derived_dates' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_balance` WHERE NOT ((STATUS IN ('PENDING_FISCAL_REVIEW','REJECTED')
            AND ISSUED_AT IS NULL AND EXPIRES_AT IS NULL
            AND AVAILABLE_PROMOTIONAL_AMOUNT = 0)
        OR (STATUS IN ('ACTIVE','CANCELLED','EXPIRED')
            AND ISSUED_AT IS NOT NULL AND EXPIRES_AT IS NOT NULL
            AND EXPIRES_AT > ISSUED_AT))
UNION ALL
SELECT 'novice_promotion_derived_balance' AS TABLE_NAME, 'chk_novice_derived_source' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_balance` WHERE NOT ((
            SOURCE_UUID_APPLICATION IS NOT NULL
            AND SOURCE_UUID_DERIVED_APPLICATION IS NULL
            AND SOURCE_UUID_TRANSFER IS NULL
            AND PARENT_UUID_DERIVED_BALANCE IS NULL
        )
        OR (
            SOURCE_UUID_APPLICATION IS NULL
            AND SOURCE_UUID_DERIVED_APPLICATION IS NOT NULL
            AND SOURCE_UUID_TRANSFER IS NULL
            AND PARENT_UUID_DERIVED_BALANCE IS NOT NULL
        )
        OR (
            SOURCE_UUID_APPLICATION IS NULL
            AND SOURCE_UUID_DERIVED_APPLICATION IS NULL
            AND SOURCE_UUID_TRANSFER IS NOT NULL
        ))
UNION ALL
SELECT 'novice_promotion_derived_balance' AS TABLE_NAME, 'chk_novice_derived_status' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_derived_balance` WHERE NOT (STATUS IN ('PENDING_FISCAL_REVIEW','REJECTED','ACTIVE','CANCELLED','EXPIRED'))
UNION ALL
SELECT 'novice_promotion_email_challenge' AS TABLE_NAME, 'chk_novice_email_challenge_attempts' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_email_challenge` WHERE NOT (FAILED_ATTEMPTS >= 0 AND FAILED_ATTEMPTS <= 5)
UNION ALL
SELECT 'novice_promotion_grant' AS TABLE_NAME, 'chk_novice_available_range' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_grant` WHERE NOT (AVAILABLE_AMOUNT >= 0 AND AVAILABLE_AMOUNT <= ORIGINAL_CASH_AMOUNT)
UNION ALL
SELECT 'novice_promotion_grant' AS TABLE_NAME, 'chk_novice_original_positive' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_grant` WHERE NOT (ORIGINAL_CASH_AMOUNT > 0)
UNION ALL
SELECT 'novice_promotion_root_refund_recovery' AS TABLE_NAME, 'chk_novice_recovery_resolution_evidence' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_root_refund_recovery` WHERE NOT ((STATUS = 'PENDING_RECOVERY'
            AND RESOLUTION_ID IS NULL
            AND RESOLVED_BY IS NULL
            AND RESOLUTION_EVIDENCE_REF IS NULL)
        OR (STATUS <> 'PENDING_RECOVERY'
            AND RESOLUTION_ID IS NOT NULL
            AND RESOLVED_BY IS NOT NULL
            AND RESOLUTION_EVIDENCE_REF IS NOT NULL))
UNION ALL
SELECT 'novice_promotion_root_refund_recovery' AS TABLE_NAME, 'chk_novice_root_refund_recovery_amount' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_root_refund_recovery` WHERE NOT (AMOUNT > 0)
UNION ALL
SELECT 'novice_promotion_root_refund_recovery' AS TABLE_NAME, 'chk_novice_root_refund_recovery_resolution' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_root_refund_recovery` WHERE NOT ((STATUS = 'PENDING_RECOVERY'
            AND RESOLVED_AT IS NULL AND RESOLUTION_CODE IS NULL)
        OR (STATUS <> 'PENDING_RECOVERY'
            AND RESOLVED_AT IS NOT NULL AND RESOLUTION_CODE IS NOT NULL))
UNION ALL
SELECT 'novice_promotion_root_refund_recovery' AS TABLE_NAME, 'chk_novice_root_refund_recovery_source' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_root_refund_recovery` WHERE NOT (SOURCE_KIND IN ('ORIGINAL_APPLICATION','DERIVED_APPLICATION','TRANSFER'))
UNION ALL
SELECT 'novice_promotion_root_refund_recovery' AS TABLE_NAME, 'chk_novice_root_refund_recovery_status' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_root_refund_recovery` WHERE NOT (STATUS IN ('PENDING_RECOVERY','RECOVERED','WAIVED','CANCELLED'))
UNION ALL
SELECT 'novice_promotion_root_refund_review' AS TABLE_NAME, 'chk_novice_origin_refund_execution_evidence' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_root_refund_review` WHERE NOT ((STATUS NOT IN ('EXECUTED','RECOVERY_RESOLVED'))
        OR (
            ORIGIN_REFUND_EVIDENCE_ID IS NOT NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT > 0
        ))
UNION ALL
SELECT 'novice_promotion_root_refund_review' AS TABLE_NAME, 'chk_novice_root_refund_decision' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_root_refund_review` WHERE NOT ((
            STATUS = 'PENDING_APPROVAL'
            AND DECIDED_BY IS NULL
            AND DECISION_REASON IS NULL
            AND DECIDED_AT IS NULL
            AND EXECUTED_AT IS NULL
            AND APPROVAL_DECISION_ID IS NULL
            AND APPROVAL_EVIDENCE_REF IS NULL
            AND ORIGIN_REFUND_EVIDENCE_ID IS NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NULL
            AND RECOVERY_COMPLETED_AT IS NULL
            AND RECOVERY_SUMMARY_JSON IS NULL
        )
        OR (
            STATUS = 'APPROVED_WAITING_REFUND'
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON = 'APPROVED_ROOT_REFUND'
            AND DECIDED_AT IS NOT NULL
            AND EXECUTED_AT IS NULL
            AND APPROVAL_DECISION_ID IS NOT NULL
            AND APPROVAL_EVIDENCE_REF IS NOT NULL
            AND ORIGIN_REFUND_EVIDENCE_ID IS NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NULL
            AND RECOVERY_COMPLETED_AT IS NULL
            AND RECOVERY_SUMMARY_JSON IS NULL
        )
        OR (
            STATUS IN ('REJECTED','CANCELLED')
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON IS NOT NULL
            AND DECIDED_AT IS NOT NULL
            AND EXECUTED_AT IS NULL
            AND ORIGIN_REFUND_EVIDENCE_ID IS NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NULL
            AND RECOVERY_COMPLETED_AT IS NULL
            AND RECOVERY_SUMMARY_JSON IS NULL
        )
        OR (
            STATUS = 'EXECUTED'
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON = 'APPROVED_ROOT_REFUND'
            AND DECIDED_AT IS NOT NULL
            AND EXECUTED_AT IS NOT NULL
            AND APPROVAL_DECISION_ID IS NOT NULL
            AND APPROVAL_EVIDENCE_REF IS NOT NULL
            AND ORIGIN_REFUND_EVIDENCE_ID IS NOT NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT > 0
            AND RECOVERY_COMPLETED_AT IS NULL
            AND RECOVERY_SUMMARY_JSON IS NULL
        )
        OR (
            STATUS = 'RECOVERY_RESOLVED'
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON = 'APPROVED_ROOT_REFUND'
            AND DECIDED_AT IS NOT NULL
            AND EXECUTED_AT IS NOT NULL
            AND APPROVAL_DECISION_ID IS NOT NULL
            AND APPROVAL_EVIDENCE_REF IS NOT NULL
            AND ORIGIN_REFUND_EVIDENCE_ID IS NOT NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT > 0
            AND RECOVERY_COMPLETED_AT IS NOT NULL
            AND RECOVERY_SUMMARY_JSON IS NOT NULL
        ))
UNION ALL
SELECT 'novice_promotion_root_refund_review' AS TABLE_NAME, 'chk_novice_root_refund_status' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `novice_promotion_root_refund_review` WHERE NOT (STATUS IN (
            'PENDING_APPROVAL',
            'APPROVED_WAITING_REFUND',
            'REJECTED',
            'CANCELLED',
            'EXECUTED',
            'RECOVERY_RESOLVED'
        ))
UNION ALL
SELECT 'usoc_lifecycle_execution' AS TABLE_NAME, 'chk_usoc_lifecycle_operation' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `usoc_lifecycle_execution` WHERE NOT (OPERATION IN ('CANCELLATION', 'COURSE_CHANGE'))
UNION ALL
SELECT 'usoc_lifecycle_execution' AS TABLE_NAME, 'chk_usoc_lifecycle_state' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `usoc_lifecycle_execution` WHERE NOT (STATE IN ('REQUESTED', 'COMPLETED', 'REVIEW_REQUIRED'))
UNION ALL
SELECT 'usoc_validation_decision' AS TABLE_NAME, 'chk_usoc_validation_desired' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `usoc_validation_decision` WHERE NOT (DESIRED_VALID_DESC IN (1, 2))
UNION ALL
SELECT 'usoc_validation_decision' AS TABLE_NAME, 'chk_usoc_validation_state' AS CHECK_NAME, COUNT(*) AS VIOLATING_ROWS FROM `usoc_validation_decision` WHERE NOT (STATE IN ('REQUESTED', 'COMMITTED', 'REVIEW_REQUIRED'))
ORDER BY TABLE_NAME,CHECK_NAME;
