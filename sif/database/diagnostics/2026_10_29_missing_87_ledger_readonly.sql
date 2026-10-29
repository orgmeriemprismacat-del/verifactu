-- READ ONLY, SIF_DEV physical review from snapshot 28/10/2026.
-- 58 files from ledger have identical Git blobs to 16/10 audited state.
-- 87 more canonical migrations are not recorded in the supplied dump ledger.
-- Missing ledger row != missing DDL; physical check required before runner.
SELECT DATABASE() AS selected_schema;
SELECT COUNT(*) AS ledger_rows FROM sif_schema_migration;
WITH candidate AS (
SELECT '2026_10_02_000033_allow_usoc_course_change_execution.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_04_000001_harden_uc010_version_governance.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_04_000002_harden_uc010_singleton_state.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_04_000033_serialize_usoc_validation_by_inscription.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000001_add_aeat_attempt_release_id.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000001_add_debt_claim_case.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000001_guard_active_usoc_course_change.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000001_harden_uc010_declaration_immutability.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000002_add_notification_cancellation.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000002_harden_uc010_single_activation.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000003_normalize_uc010_declaration_status.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000004_harden_uc010_state_pointer.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000005_harden_uc010_version_state_machine.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000006_harden_uc010_authoritative_inserts.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000007_harden_uc010_authoritative_clock.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000008_add_seed_migration_ledger.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000009_harden_uc010_state_lock_version.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000010_harden_uc010_activation_chain.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000011_normalize_uc010_legacy_active_lock.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_08_000012_harden_uc010_activation_trace_immutability.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_09_000038_add_novice_secretary_decision_journal.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_11_000001_add_sif_panel_dashboard.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_11_000001_index_uc074_approval_lookup.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_11_000002_add_commercial_course_invoice_coverage.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_11_000002_add_redsys_course_balance_lock.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_11_000002_course_redsys_fiscal_links.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_11_000003_course_receipt_invoice_allocations.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000005_shared_receipt_fund_ownership.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000006_create_enrollment_payment_flow_lock.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000007_shared_verified_receipt_owner.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000008_manual_shared_receipt_payer_source.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000010_add_redsys_intent_revocation.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000011_add_payment_link_source_block.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000012_add_withdrawn_course_debt_authorization.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000015_group_school_payer_assumption.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_12_000016_group_school_administrative_evidence.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_14_000000_prepare_web_invoice_relation_outbox.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_14_000001_add_redsys_signed_callback_evidence.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_14_000001_add_web_invoice_relation_outbox.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_16_000001_add_verified_course_intent_retirement.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_16_000044_add_fact_relation_maintenance_commands.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_16_000047_add_legacy_summary_projection_journal.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_16_000048_add_legacy_summary_revisions.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_16_000116_add_discount_evidence_review_work.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_17_000020_uc020b_operation_request_grant.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_23_000001_uc023_independent_attested_receipt.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_23_000002_uc023_human_bank_review.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_24_000001_uc023_fiscal_approval.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_24_000090_uc090_late_discount_customer_choice.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_26_000001_add_atomic_incident_commands.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_26_000002_uc087_academic_participant_capacity.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_26_000090_uc090_postpay_commercial_approval.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_26_000091_uc090_postpay_coverage.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_26_000092_uc090_canonical_outcome.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000001_add_legacy_reconciliation_commands.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000001_add_recipient_scoped_checkout.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000080_external_fiscal_document_grants.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000093_uc090_postpayment_request.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000094_uc090_grant_intake_link.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000095_uc090_commercial_authorities.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000096_uc090_approved_price.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000097_uc090_private_review.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000098_uc090_price_authority.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000099_uc090_postpayment_private_proof.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000100_uc090_notification_outbox.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000101_uc090_delivery_ack.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000102_uc090_payer_consent.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000103_uc090_independent_refund.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_27_000104_uc090_refund_review_grant.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000035_add_fiscal_audit_grants.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000105_uc090_notification_recovery_grant.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000106_uc090_family_contract_scope.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000107_uc090_family_fiscal_allocation.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000108_uc090_family_payer_allocation.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000109_uc090_family_payer_lot_reservation.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000110_uc090_family_payer_consent.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000111_uc090_family_credit_settlement.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000112_uc090_family_refund_attestation.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000113_uc090_family_notification_contact.sql' AS MIGRATION_FILE
UNION ALL
SELECT '2026_10_28_000114_uc090_family_notification_reconciliation.sql' AS MIGRATION_FILE
)
SELECT candidate.MIGRATION_FILE,
       CASE WHEN m.MIGRATION_FILE IS NULL THEN 'NO_LEDGER_ENTRY_INSPECT_DDL'
            ELSE 'LEDGER_ENTRY_VERIFY_SHA_AND_PHYSICAL_SHAPE' END AS review_state,
       m.SHA256 AS physically_registered_sha256,
       m.APPLIED_AT
FROM candidate LEFT JOIN sif_schema_migration m
 ON m.MIGRATION_FILE=candidate.MIGRATION_FILE
ORDER BY candidate.MIGRATION_FILE;
