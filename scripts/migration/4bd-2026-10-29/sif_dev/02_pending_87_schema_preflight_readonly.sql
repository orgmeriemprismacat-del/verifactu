-- SIF_DEV: 87 migration-files physical prerequisites, READ ONLY.
-- Based on main as of 2026-10-28. NEVER seed ledger from this file.
-- This is a snapshot-sensitive DIAGNOSTIC, not proof of DDL/constraint compatibility.
SELECT DATABASE() AS connected_database, VERSION() AS server_version;
SELECT MIGRATION_FILE,SHA256,APPLIED_AT FROM sif_dev.sif_schema_migration
 ORDER BY MIGRATION_FILE;
-- 74 table names expected to be absent before the pending migrations.
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES
WHERE TABLE_SCHEMA='sif_dev' AND TABLE_NAME IN ('debt_claim_case', 'debt_claim_event', 'historical_invoice_legacy_coverage', 'sif_seed_migration', 'novice_secretary_decision_journal', 'commercial_course_invoice_coverage', 'redsys_course_balance_lock', 'course_payment_fiscal_link', 'course_payment_fiscal_allocation', 'shared_receipt_fund_ownership', 'enrollment_payment_flow_lock', 'shared_receipt_verified_owner', 'manual_shared_receipt_payer_source', 'redsys_payment_intent_revocation', 'payment_link_source_block', 'withdrawn_course_debt_authorization', 'withdrawn_course_debt_link_cancellation', 'group_school_payer_assumption', 'web_invoice_relation_outbox', 'web_invoice_relation_projection_event', 'redsys_signed_callback_evidence', 'redsys_verified_intent_retirement', 'fact_relation_maintenance_command', 'sif_legacy_summary_projection', 'sif_legacy_summary_projection_item', 'sif_legacy_summary_projection_event', 'sif_legacy_summary_revision', 'discount_evidence_access_grant', 'discount_evidence_work', 'discount_evidence_hold', 'uc020b_operation_request_grant', 'manual_first_fraction_attested_receipt', 'manual_bank_human_review', 'uc023_fiscal_approval', 'uc090_late_discount_choice', 'sif_incident_command_actor', 'sif_incident_atomic_command', 'sif_incident_command_binding', 'uc090_postpayment_commercial_approval', 'uc090_postpayment_coverage', 'uc090_canonical_outcome', 'legacy_reconciliation_command', 'commercial_operation_line_recipient', 'shared_recipient_payment_request', 'fiscal_document_identity_binding', 'fiscal_document_access_grant', 'uc090_postpayment_request', 'uc090_grant_intake_link', 'uc090_postpayment_reviewer_grant', 'uc090_postpayment_rule_registry', 'uc090_postpayment_approved_price', 'uc090_postpayment_reviewed_proof', 'uc090_postpayment_price_authority', 'uc090_postpayment_proof_upload', 'uc090_postpayment_proof_attachment', 'uc090_postpayment_proof_decision', 'uc090_notification_outbox', 'uc090_payer_context', 'uc090_payer_mandate', 'uc090_payer_consent', 'uc090_refund_attested_confirmation', 'fiscal_audit_grant', 'fiscal_audit_grant_invoice', 'uc090_family_contract_scope', 'uc090_family_fiscal_allocation', 'uc090_family_payer_allocation', 'uc090_family_payer_lot_reservation', 'uc090_family_payer_case', 'uc090_family_payer_consent', 'uc090_family_settlement_outcome', 'uc090_family_notification_outbox', 'uc090_family_refund_attestation', 'uc090_family_notification_contact', 'uc090_family_notification_reconciliation')
ORDER BY TABLE_NAME;
-- 5 physically existing panel tables must match the canonical 2026_10_11_000001 DDL.
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES
WHERE TABLE_SCHEMA='sif_dev' AND TABLE_NAME IN ('sif_panel_notification', 'sif_panel_notification_target', 'sif_panel_notification_user_state', 'sif_dashboard_user_preference', 'sif_dashboard_alert_rule')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='sif_dev' AND TABLE_NAME IN ('sif_panel_notification', 'sif_panel_notification_target', 'sif_panel_notification_user_state', 'sif_dashboard_user_preference', 'sif_dashboard_alert_rule')
ORDER BY TABLE_NAME, ORDINAL_POSITION;
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='sif_dev' AND TABLE_NAME IN ('sif_panel_notification', 'sif_panel_notification_target', 'sif_panel_notification_user_state', 'sif_dashboard_user_preference', 'sif_dashboard_alert_rule')
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;
SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE,ENFORCED
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='sif_dev' AND TABLE_NAME IN ('sif_panel_notification', 'sif_panel_notification_target', 'sif_panel_notification_user_state', 'sif_dashboard_user_preference', 'sif_dashboard_alert_rule')
ORDER BY TABLE_NAME,CONSTRAINT_NAME;
-- Missing 7 critical fields are handled ONLY through canonical migration SQL.
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,EXTRA FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='sif_dev' AND (
  (TABLE_NAME='aeat_submission_attempt' AND COLUMN_NAME='RELEASE_ID') OR
  (TABLE_NAME='notification_outbox' AND COLUMN_NAME IN ('CANCELLED_AT','CANCEL_REASON')) OR
  (TABLE_NAME='usoc_validation_decision' AND COLUMN_NAME='ACTIVE_ID_INSC') OR
  (TABLE_NAME='usoc_lifecycle_execution' AND COLUMN_NAME='ACTIVE_COURSE_CHANGE_KEY') OR
  (TABLE_NAME='enrollment_fund_movement' AND COLUMN_NAME IN ('SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA')))
ORDER BY TABLE_NAME,COLUMN_NAME;
