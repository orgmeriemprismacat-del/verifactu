-- Reconcile CHECKs physically absent from the registered original58 baseline.
-- ADD-only. Latest canonical producers win; no historical states are revived.
-- Use MigrationRunner with SifBaselineCheckReconciliationGuard before execution.
-- This source neither records a ledger nor repairs divergent names/clauses/data.
-- No row changes, grants, triggers, fiscal objects, payments or notifications.

-- course_change_economic_movement.chk_course_change_economic_amount; latest producer 2026_10_04_000035_add_course_change_orchestration.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='course_change_economic_movement' AND CONSTRAINT_NAME='chk_course_change_economic_amount' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `course_change_economic_movement` ADD CONSTRAINT `chk_course_change_economic_amount` CHECK (AMOUNT >= 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- course_change_economic_movement.chk_course_change_economic_type; latest producer 2026_10_04_000035_add_course_change_orchestration.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='course_change_economic_movement' AND CONSTRAINT_NAME='chk_course_change_economic_type' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `course_change_economic_movement` ADD CONSTRAINT `chk_course_change_economic_type` CHECK (MOVEMENT_TYPE IN (
            ''REALLOCATE_COLLECTED_FUNDS'',
            ''RECEIVABLE'',
            ''APPLY_CREDIT'',
            ''REFUND_EXCESS'',
            ''CREATE_CREDIT_EXCESS'',
            ''NO_MOVEMENT''
        ))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- course_change_event.chk_course_change_status; latest producer 2026_10_08_000001_add_course_change_economic_pending.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='course_change_event' AND CONSTRAINT_NAME='chk_course_change_status' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `course_change_event` ADD CONSTRAINT `chk_course_change_status` CHECK (STATUS IN (
            ''FISCAL_PENDING'',
            ''ECONOMIC_PENDING'',
            ''ACADEMIC_PENDING'',
            ''COMMUNICATION_PENDING'',
            ''COMPLETED'',
            ''FAILED_REQUIRES_REVIEW''
        ))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- course_change_phase_event.chk_course_change_phase; latest producer 2026_10_04_000035_add_course_change_orchestration.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='course_change_phase_event' AND CONSTRAINT_NAME='chk_course_change_phase' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `course_change_phase_event` ADD CONSTRAINT `chk_course_change_phase` CHECK (PHASE IN (
            ''CONFIRMATION'',
            ''EVENT'',
            ''ECONOMIC'',
            ''FISCAL'',
            ''ACADEMIC'',
            ''COMMUNICATIONS''
        ))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- credit_balance.chk_credit_balance_idempotency_pair; latest producer 2026_10_03_000033_add_credit_balance_idempotency.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='credit_balance' AND CONSTRAINT_NAME='chk_credit_balance_idempotency_pair' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `credit_balance` ADD CONSTRAINT `chk_credit_balance_idempotency_pair` CHECK ((IDEMPOTENCY_KEY IS NULL AND IDEMPOTENCY_PAYLOAD_HASH IS NULL)
        OR
        (IDEMPOTENCY_KEY IS NOT NULL AND IDEMPOTENCY_PAYLOAD_HASH IS NOT NULL))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- discount_evidence.chk_discount_evidence_storage_dates; latest producer 2026_09_30_000031_harden_novice_evidence_storage.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='discount_evidence' AND CONSTRAINT_NAME='chk_discount_evidence_storage_dates' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `discount_evidence` ADD CONSTRAINT `chk_discount_evidence_storage_dates` CHECK ((STORAGE_STATUS = ''PREPARED''
            AND STORED_AT IS NULL AND DELETED_AT IS NULL)
        OR (STORAGE_STATUS = ''READY''
            AND STORED_AT IS NOT NULL AND DELETED_AT IS NULL)
        OR (STORAGE_STATUS = ''FAILED''
            AND STORED_AT IS NULL
            AND STORAGE_FAILED_AT IS NOT NULL
            AND LAST_STORAGE_ERROR_CODE IS NOT NULL)
        OR (STORAGE_STATUS = ''DELETED''
            AND DELETED_AT IS NOT NULL
            AND DELETION_PROOF_HASH IS NOT NULL)
        OR STORAGE_STATUS = ''LEGACY_UNVERIFIED'')','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- discount_evidence.chk_discount_evidence_storage_status; latest producer 2026_09_30_000031_harden_novice_evidence_storage.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='discount_evidence' AND CONSTRAINT_NAME='chk_discount_evidence_storage_status' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `discount_evidence` ADD CONSTRAINT `chk_discount_evidence_storage_status` CHECK (STORAGE_STATUS IN (
            ''LEGACY_UNVERIFIED'',
            ''PREPARED'',
            ''READY'',
            ''FAILED'',
            ''DELETED''
        ))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- enrollment_cancellation_case.chk_cancellation_case_state; latest producer 2026_10_04_000035_add_enrollment_cancellation_case.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_cancellation_case' AND CONSTRAINT_NAME='chk_cancellation_case_state' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `enrollment_cancellation_case` ADD CONSTRAINT `chk_cancellation_case_state` CHECK (STATE IN (
            ''ADMIN_REGISTERED'',
            ''DECISION_REQUIRED'',
            ''ECONOMIC_FISCAL_APPLIED'',
            ''ACADEMIC_APPLIED'',
            ''ACADEMIC_REVIEW_REQUIRED'',
            ''COMMUNICATION_QUEUED'',
            ''COMPLETED'',
            ''REVIEW_REQUIRED''
        ))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- enrollment_fund_movement.chk_enrollment_fund_amount; latest producer 2026_09_30_000030_add_enrollment_fund_movement.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement' AND CONSTRAINT_NAME='chk_enrollment_fund_amount' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `enrollment_fund_movement` ADD CONSTRAINT `chk_enrollment_fund_amount` CHECK (IMPORT > 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- enrollment_fund_movement.chk_enrollment_fund_order; latest producer 2026_09_30_000030_add_enrollment_fund_movement.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement' AND CONSTRAINT_NAME='chk_enrollment_fund_order' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `enrollment_fund_movement` ADD CONSTRAINT `chk_enrollment_fund_order` CHECK (ORDRE > 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- enrollment_fund_movement.chk_enrollment_fund_parties; latest producer 2026_10_04_000036_extend_enrollment_fund_non_return.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement' AND CONSTRAINT_NAME='chk_enrollment_fund_parties' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `enrollment_fund_movement` ADD CONSTRAINT `chk_enrollment_fund_parties` CHECK ((MOVEMENT_TYPE = ''EXTERNAL_ALLOCATION''
            AND ID_INSC_ORIGEN IS NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND UUID_PAYMENT IS NOT NULL
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = ''COMPENSATION_ALLOCATION''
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
        (MOVEMENT_TYPE = ''INTERNAL_TRANSFER''
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND ID_INSC_ORIGEN <> ID_INSC_DESTI
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = ''REFUND_EXIT''
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_PAYMENT IS NOT NULL
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = ''CREDIT_CREATE''
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_CREDIT IS NOT NULL)
        OR
        (MOVEMENT_TYPE = ''NON_RETURN_EXIT''
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_PAYMENT IS NULL
            AND UUID_CREDIT IS NULL
            AND UUID_FACTURA IS NULL
            AND ID_FACTURA_LINIA IS NULL)
        OR
        (MOVEMENT_TYPE = ''REVERSAL''
            AND REVERSES_UUID_MOVEMENT IS NOT NULL))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- enrollment_fund_movement.chk_enrollment_fund_type; latest producer 2026_10_04_000036_extend_enrollment_fund_non_return.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement' AND CONSTRAINT_NAME='chk_enrollment_fund_type' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `enrollment_fund_movement` ADD CONSTRAINT `chk_enrollment_fund_type` CHECK (MOVEMENT_TYPE IN (
            ''EXTERNAL_ALLOCATION'',
            ''INTERNAL_TRANSFER'',
            ''REVERSAL'',
            ''COMPENSATION_ALLOCATION'',
            ''REFUND_EXIT'',
            ''CREDIT_CREATE'',
            ''NON_RETURN_EXIT''
        ))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- enrollment_fund_movement_provenance.chk_fund_provenance_amount; latest producer 2026_10_08_000002_add_enrollment_fund_provenance.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_provenance' AND CONSTRAINT_NAME='chk_fund_provenance_amount' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `enrollment_fund_movement_provenance` ADD CONSTRAINT `chk_fund_provenance_amount` CHECK (IMPORT > 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- enrollment_fund_movement_provenance.chk_fund_provenance_not_self; latest producer 2026_10_08_000002_add_enrollment_fund_provenance.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_provenance' AND CONSTRAINT_NAME='chk_fund_provenance_not_self' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `enrollment_fund_movement_provenance` ADD CONSTRAINT `chk_fund_provenance_not_self` CHECK (UUID_MOVEMENT <> UUID_SOURCE_MOVEMENT)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- enrollment_fund_movement_provenance.chk_fund_provenance_order; latest producer 2026_10_08_000002_add_enrollment_fund_provenance.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_provenance' AND CONSTRAINT_NAME='chk_fund_provenance_order' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `enrollment_fund_movement_provenance` ADD CONSTRAINT `chk_fund_provenance_order` CHECK (ORDRE > 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- enrollment_fund_movement_provenance.chk_fund_provenance_type; latest producer 2026_10_08_000002_add_enrollment_fund_provenance.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_provenance' AND CONSTRAINT_NAME='chk_fund_provenance_type' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `enrollment_fund_movement_provenance` ADD CONSTRAINT `chk_fund_provenance_type` CHECK (RELATION_TYPE IN (''CONSUMES''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_application.chk_novice_application_positive; latest producer 2026_09_25_000012_add_novice_promotion_application.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_application' AND CONSTRAINT_NAME='chk_novice_application_positive' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_application` ADD CONSTRAINT `chk_novice_application_positive` CHECK (AMOUNT > 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_application.chk_novice_application_reservation_dates; latest producer 2026_09_25_000012_add_novice_promotion_application.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_application' AND CONSTRAINT_NAME='chk_novice_application_reservation_dates' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_application` ADD CONSTRAINT `chk_novice_application_reservation_dates` CHECK (RESERVATION_EXPIRES_AT > RESERVED_AT)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_application.chk_novice_application_status; latest producer 2026_09_25_000012_add_novice_promotion_application.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_application' AND CONSTRAINT_NAME='chk_novice_application_status' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_application` ADD CONSTRAINT `chk_novice_application_status` CHECK (STATUS IN (''RESERVED'',''APPLIED'',''RELEASED'',''REVERSED''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_application_transfer.chk_novice_transfer_amount; latest producer 2026_09_25_000013_add_novice_promotion_lineage.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_application_transfer' AND CONSTRAINT_NAME='chk_novice_transfer_amount' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_application_transfer` ADD CONSTRAINT `chk_novice_transfer_amount` CHECK (AMOUNT > 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_application_transfer.chk_novice_transfer_closed_state; latest producer 2026_09_26_000019_close_confirmed_transfer_into_derived_balance.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_application_transfer' AND CONSTRAINT_NAME='chk_novice_transfer_closed_state' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_application_transfer` ADD CONSTRAINT `chk_novice_transfer_closed_state` CHECK ((STATUS = ''CANCELLED'' AND CLOSED_AT IS NOT NULL AND CLOSE_REASON IS NOT NULL)
        OR STATUS <> ''CANCELLED'')','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_application_transfer.chk_novice_transfer_confirmation_evidence; latest producer 2026_09_25_000016_confirm_novice_promotion_course_transfer.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_application_transfer' AND CONSTRAINT_NAME='chk_novice_transfer_confirmation_evidence' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_application_transfer` ADD CONSTRAINT `chk_novice_transfer_confirmation_evidence` CHECK ((STATUS <> ''CONFIRMED'')
        OR (CONFIRMED_AT IS NOT NULL
            AND UUID_DESTINATION_FACTURA IS NOT NULL
            AND FINAL_NET_AMOUNT IS NOT NULL AND FINAL_NET_AMOUNT >= 0
            AND ORDINARY_NET_BEFORE_PROMOTION IS NOT NULL
            AND ORDINARY_NET_BEFORE_PROMOTION >= AMOUNT
            AND FINAL_NET_AMOUNT = ORDINARY_NET_BEFORE_PROMOTION - AMOUNT
            AND APPROVAL_DECISION_ID IS NOT NULL
            AND APPROVED_BY IS NOT NULL AND APPROVED_AT IS NOT NULL))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_application_transfer.chk_novice_transfer_different_dest; latest producer 2026_09_25_000013_add_novice_promotion_lineage.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_application_transfer' AND CONSTRAINT_NAME='chk_novice_transfer_different_dest' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_application_transfer` ADD CONSTRAINT `chk_novice_transfer_different_dest` CHECK (FROM_UUID_OPERATION <> TO_UUID_OPERATION)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_application_transfer.chk_novice_transfer_source; latest producer 2026_09_25_000013_add_novice_promotion_lineage.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_application_transfer' AND CONSTRAINT_NAME='chk_novice_transfer_source' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_application_transfer` ADD CONSTRAINT `chk_novice_transfer_source` CHECK ((PREVIOUS_UUID_TRANSFER IS NULL AND (
            (UUID_ORIGINAL_APPLICATION IS NOT NULL AND UUID_DERIVED_APPLICATION IS NULL)
            OR (UUID_ORIGINAL_APPLICATION IS NULL AND UUID_DERIVED_APPLICATION IS NOT NULL)
        ))
        OR (PREVIOUS_UUID_TRANSFER IS NOT NULL
            AND PREVIOUS_UUID_TRANSFER <> UUID_TRANSFER
            AND UUID_ORIGINAL_APPLICATION IS NULL AND UUID_DERIVED_APPLICATION IS NULL))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_application_transfer.chk_novice_transfer_status; latest producer 2026_09_25_000013_add_novice_promotion_lineage.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_application_transfer' AND CONSTRAINT_NAME='chk_novice_transfer_status' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_application_transfer` ADD CONSTRAINT `chk_novice_transfer_status` CHECK (STATUS IN (''PENDING_FISCAL_REVIEW'',''CONFIRMED'',''CANCELLED''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_code_outbox.chk_novice_code_attempts; latest producer 2026_09_23_000009_add_novice_promotion_code_outbox.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_code_outbox' AND CONSTRAINT_NAME='chk_novice_code_attempts' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_code_outbox` ADD CONSTRAINT `chk_novice_code_attempts` CHECK (ATTEMPTS >= 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_code_outbox.chk_novice_code_status; latest producer 2026_09_23_000009_add_novice_promotion_code_outbox.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_code_outbox' AND CONSTRAINT_NAME='chk_novice_code_status' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_code_outbox` ADD CONSTRAINT `chk_novice_code_status` CHECK (STATUS IN (''PREPARED'', ''SENDING'', ''SENT'', ''FAILED''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_application.chk_novice_derived_application_amount; latest producer 2026_09_25_000013_add_novice_promotion_lineage.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_application' AND CONSTRAINT_NAME='chk_novice_derived_application_amount' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_application` ADD CONSTRAINT `chk_novice_derived_application_amount` CHECK (AMOUNT > 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_application.chk_novice_derived_application_applied; latest producer 2026_09_26_000017_harden_novice_derived_application_redemption.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_application' AND CONSTRAINT_NAME='chk_novice_derived_application_applied' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_application` ADD CONSTRAINT `chk_novice_derived_application_applied` CHECK ((STATUS = ''APPLIED''
            AND UUID_DESTINATION_FACTURA IS NOT NULL
            AND APPLIED_AT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT >= AMOUNT)
        OR STATUS <> ''APPLIED'')','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_application.chk_novice_derived_application_converted; latest producer 2026_09_29_000028_close_derived_application_into_child_balance.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_application' AND CONSTRAINT_NAME='chk_novice_derived_application_converted' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_application` ADD CONSTRAINT `chk_novice_derived_application_converted` CHECK ((STATUS = ''CONVERTED_TO_DERIVED''
            AND CLOSED_AT IS NOT NULL
            AND REASON_CODE = ''CONVERTED_TO_DERIVED'')
        OR STATUS <> ''CONVERTED_TO_DERIVED'')','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_application.chk_novice_derived_application_released; latest producer 2026_09_26_000017_harden_novice_derived_application_redemption.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_application' AND CONSTRAINT_NAME='chk_novice_derived_application_released' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_application` ADD CONSTRAINT `chk_novice_derived_application_released` CHECK ((STATUS = ''RELEASED'' AND RELEASED_AT IS NOT NULL AND REASON_CODE IS NOT NULL)
        OR STATUS <> ''RELEASED'')','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_application.chk_novice_derived_application_reservation; latest producer 2026_09_26_000017_harden_novice_derived_application_redemption.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_application' AND CONSTRAINT_NAME='chk_novice_derived_application_reservation' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_application` ADD CONSTRAINT `chk_novice_derived_application_reservation` CHECK ((STATUS = ''RESERVED''
            AND REQUEST_FINGERPRINT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT >= AMOUNT
            AND RESERVATION_EXPIRES_AT IS NOT NULL
            AND RESERVATION_EXPIRES_AT > RESERVED_AT
            AND APPLIED_AT IS NULL AND RELEASED_AT IS NULL)
        OR STATUS <> ''RESERVED'')','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_application.chk_novice_derived_application_status; latest producer 2026_09_25_000013_add_novice_promotion_lineage.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_application' AND CONSTRAINT_NAME='chk_novice_derived_application_status' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_application` ADD CONSTRAINT `chk_novice_derived_application_status` CHECK (STATUS IN (''RESERVED'',''APPLIED'',''TRANSFERRED'',''CONVERTED_TO_DERIVED'',
                   ''RELEASED'',''CANCELLED''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_application.chk_novice_derived_application_transferred; latest producer 2026_09_27_000020_harden_successive_novice_transfer_sources.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_application' AND CONSTRAINT_NAME='chk_novice_derived_application_transferred' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_application` ADD CONSTRAINT `chk_novice_derived_application_transferred` CHECK ((STATUS = ''TRANSFERRED''
            AND CLOSED_AT IS NOT NULL
            AND REASON_CODE = ''TRANSFERRED_TO_COURSE'')
        OR STATUS <> ''TRANSFERRED'')','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_balance.chk_novice_derived_amounts; latest producer 2026_09_25_000013_add_novice_promotion_lineage.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_balance' AND CONSTRAINT_NAME='chk_novice_derived_amounts' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_balance` ADD CONSTRAINT `chk_novice_derived_amounts` CHECK (PROMOTIONAL_ORIGIN_AMOUNT > 0
        AND AVAILABLE_PROMOTIONAL_AMOUNT >= 0
        AND AVAILABLE_PROMOTIONAL_AMOUNT <= PROMOTIONAL_ORIGIN_AMOUNT)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_balance.chk_novice_derived_dates; latest producer 2026_09_25_000015_reject_pending_novice_derived_review.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_balance' AND CONSTRAINT_NAME='chk_novice_derived_dates' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_balance` ADD CONSTRAINT `chk_novice_derived_dates` CHECK ((STATUS IN (''PENDING_FISCAL_REVIEW'',''REJECTED'')
            AND ISSUED_AT IS NULL AND EXPIRES_AT IS NULL
            AND AVAILABLE_PROMOTIONAL_AMOUNT = 0)
        OR (STATUS IN (''ACTIVE'',''CANCELLED'',''EXPIRED'')
            AND ISSUED_AT IS NOT NULL AND EXPIRES_AT IS NOT NULL
            AND EXPIRES_AT > ISSUED_AT))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_balance.chk_novice_derived_source; latest producer 2026_09_26_000018_allow_derived_balance_from_confirmed_transfer.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_balance' AND CONSTRAINT_NAME='chk_novice_derived_source' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_balance` ADD CONSTRAINT `chk_novice_derived_source` CHECK ((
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
        ))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_derived_balance.chk_novice_derived_status; latest producer 2026_09_25_000015_reject_pending_novice_derived_review.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_derived_balance' AND CONSTRAINT_NAME='chk_novice_derived_status' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_derived_balance` ADD CONSTRAINT `chk_novice_derived_status` CHECK (STATUS IN (''PENDING_FISCAL_REVIEW'',''REJECTED'',''ACTIVE'',''CANCELLED'',''EXPIRED''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_email_challenge.chk_novice_email_challenge_attempts; latest producer 2026_09_23_000011_add_novice_promotion_email_challenge.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_email_challenge' AND CONSTRAINT_NAME='chk_novice_email_challenge_attempts' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_email_challenge` ADD CONSTRAINT `chk_novice_email_challenge_attempts` CHECK (FAILED_ATTEMPTS >= 0 AND FAILED_ATTEMPTS <= 5)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_grant.chk_novice_available_range; latest producer 2026_09_22_000008_add_novice_promotion_grant.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_grant' AND CONSTRAINT_NAME='chk_novice_available_range' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_grant` ADD CONSTRAINT `chk_novice_available_range` CHECK (AVAILABLE_AMOUNT >= 0 AND AVAILABLE_AMOUNT <= ORIGINAL_CASH_AMOUNT)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_grant.chk_novice_original_positive; latest producer 2026_09_22_000008_add_novice_promotion_grant.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_grant' AND CONSTRAINT_NAME='chk_novice_original_positive' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_grant` ADD CONSTRAINT `chk_novice_original_positive` CHECK (ORIGINAL_CASH_AMOUNT > 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_root_refund_recovery.chk_novice_recovery_resolution_evidence; latest producer 2026_09_27_000023_add_novice_recovery_resolution_evidence.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_root_refund_recovery' AND CONSTRAINT_NAME='chk_novice_recovery_resolution_evidence' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_root_refund_recovery` ADD CONSTRAINT `chk_novice_recovery_resolution_evidence` CHECK ((STATUS = ''PENDING_RECOVERY''
            AND RESOLUTION_ID IS NULL
            AND RESOLVED_BY IS NULL
            AND RESOLUTION_EVIDENCE_REF IS NULL)
        OR (STATUS <> ''PENDING_RECOVERY''
            AND RESOLUTION_ID IS NOT NULL
            AND RESOLVED_BY IS NOT NULL
            AND RESOLUTION_EVIDENCE_REF IS NOT NULL))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_root_refund_recovery.chk_novice_root_refund_recovery_amount; latest producer 2026_09_27_000022_add_novice_root_refund_recovery_items.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_root_refund_recovery' AND CONSTRAINT_NAME='chk_novice_root_refund_recovery_amount' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_root_refund_recovery` ADD CONSTRAINT `chk_novice_root_refund_recovery_amount` CHECK (AMOUNT > 0)','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_root_refund_recovery.chk_novice_root_refund_recovery_resolution; latest producer 2026_09_27_000022_add_novice_root_refund_recovery_items.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_root_refund_recovery' AND CONSTRAINT_NAME='chk_novice_root_refund_recovery_resolution' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_root_refund_recovery` ADD CONSTRAINT `chk_novice_root_refund_recovery_resolution` CHECK ((STATUS = ''PENDING_RECOVERY''
            AND RESOLVED_AT IS NULL AND RESOLUTION_CODE IS NULL)
        OR (STATUS <> ''PENDING_RECOVERY''
            AND RESOLVED_AT IS NOT NULL AND RESOLUTION_CODE IS NOT NULL))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_root_refund_recovery.chk_novice_root_refund_recovery_source; latest producer 2026_09_27_000022_add_novice_root_refund_recovery_items.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_root_refund_recovery' AND CONSTRAINT_NAME='chk_novice_root_refund_recovery_source' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_root_refund_recovery` ADD CONSTRAINT `chk_novice_root_refund_recovery_source` CHECK (SOURCE_KIND IN (''ORIGINAL_APPLICATION'',''DERIVED_APPLICATION'',''TRANSFER''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_root_refund_recovery.chk_novice_root_refund_recovery_status; latest producer 2026_09_27_000022_add_novice_root_refund_recovery_items.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_root_refund_recovery' AND CONSTRAINT_NAME='chk_novice_root_refund_recovery_status' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_root_refund_recovery` ADD CONSTRAINT `chk_novice_root_refund_recovery_status` CHECK (STATUS IN (''PENDING_RECOVERY'',''RECOVERED'',''WAIVED'',''CANCELLED''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_root_refund_review.chk_novice_origin_refund_execution_evidence; latest producer 2026_09_27_000026_keep_origin_refund_evidence_after_recovery_closure.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_root_refund_review' AND CONSTRAINT_NAME='chk_novice_origin_refund_execution_evidence' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_root_refund_review` ADD CONSTRAINT `chk_novice_origin_refund_execution_evidence` CHECK ((STATUS NOT IN (''EXECUTED'',''RECOVERY_RESOLVED''))
        OR (
            ORIGIN_REFUND_EVIDENCE_ID IS NOT NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT > 0
        ))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_root_refund_review.chk_novice_root_refund_decision; latest producer 2026_09_27_000027_reconcile_novice_root_refund_states.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_root_refund_review' AND CONSTRAINT_NAME='chk_novice_root_refund_decision' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_root_refund_review` ADD CONSTRAINT `chk_novice_root_refund_decision` CHECK ((
            STATUS = ''PENDING_APPROVAL''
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
            STATUS = ''APPROVED_WAITING_REFUND''
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON = ''APPROVED_ROOT_REFUND''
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
            STATUS IN (''REJECTED'',''CANCELLED'')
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
            STATUS = ''EXECUTED''
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON = ''APPROVED_ROOT_REFUND''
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
            STATUS = ''RECOVERY_RESOLVED''
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON = ''APPROVED_ROOT_REFUND''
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
        ))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- novice_promotion_root_refund_review.chk_novice_root_refund_status; latest producer 2026_09_27_000027_reconcile_novice_root_refund_states.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_promotion_root_refund_review' AND CONSTRAINT_NAME='chk_novice_root_refund_status' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `novice_promotion_root_refund_review` ADD CONSTRAINT `chk_novice_root_refund_status` CHECK (STATUS IN (
            ''PENDING_APPROVAL'',
            ''APPROVED_WAITING_REFUND'',
            ''REJECTED'',
            ''CANCELLED'',
            ''EXECUTED'',
            ''RECOVERY_RESOLVED''
        ))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- usoc_lifecycle_execution.chk_usoc_lifecycle_operation; latest producer 2026_10_02_000033_allow_usoc_course_change_execution.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usoc_lifecycle_execution' AND CONSTRAINT_NAME='chk_usoc_lifecycle_operation' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `usoc_lifecycle_execution` ADD CONSTRAINT `chk_usoc_lifecycle_operation` CHECK (OPERATION IN (''CANCELLATION'', ''COURSE_CHANGE''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- usoc_lifecycle_execution.chk_usoc_lifecycle_state; latest producer 2026_10_02_000032_add_usoc_lifecycle_execution.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usoc_lifecycle_execution' AND CONSTRAINT_NAME='chk_usoc_lifecycle_state' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `usoc_lifecycle_execution` ADD CONSTRAINT `chk_usoc_lifecycle_state` CHECK (STATE IN (''REQUESTED'', ''COMPLETED'', ''REVIEW_REQUIRED''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- usoc_validation_decision.chk_usoc_validation_desired; latest producer 2026_09_30_000031_add_usoc_validation_decision.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usoc_validation_decision' AND CONSTRAINT_NAME='chk_usoc_validation_desired' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `usoc_validation_decision` ADD CONSTRAINT `chk_usoc_validation_desired` CHECK (DESIRED_VALID_DESC IN (1, 2))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;

-- usoc_validation_decision.chk_usoc_validation_state; latest producer 2026_09_30_000031_add_usoc_validation_decision.sql
SET @prisma_baseline_check_present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usoc_validation_decision' AND CONSTRAINT_NAME='chk_usoc_validation_state' AND CONSTRAINT_TYPE='CHECK');
SET @prisma_baseline_check_ddl := IF(@prisma_baseline_check_present=0,'ALTER TABLE `usoc_validation_decision` ADD CONSTRAINT `chk_usoc_validation_state` CHECK (STATE IN (''REQUESTED'', ''COMMITTED'', ''REVIEW_REQUIRED''))','DO 0');
PREPARE prisma_baseline_check_add FROM @prisma_baseline_check_ddl;
EXECUTE prisma_baseline_check_add;
DEALLOCATE PREPARE prisma_baseline_check_add;
