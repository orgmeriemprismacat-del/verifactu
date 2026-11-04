-- SELECT-only exact row counts; generated from the reviewed planned target inventory.
-- Execute only AFTER all selected structure is applied and with separate environment authorization.
-- Requires a consistent snapshot and reviewed writer quiescence; this SQL does not establish either.
-- A missing table is an error, never zero. Counts alone do not prove all data migrated or reconciled.
-- Empty runtime/policy tables may be correct; do not create records just to make these counts positive.
-- No USE, DDL, DML, seeds, ledger writes or fiscal activation.
SELECT 'sif_dev.academic_economic_state_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`academic_economic_state_event`
UNION ALL
SELECT 'sif_dev.academic_reconciliation_item' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`academic_reconciliation_item`
UNION ALL
SELECT 'sif_dev.address_validation_case' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`address_validation_case`
UNION ALL
SELECT 'sif_dev.aeat_submission_attempt' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`aeat_submission_attempt`
UNION ALL
SELECT 'sif_dev.aeat_worker_state' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`aeat_worker_state`
UNION ALL
SELECT 'sif_dev.backup_restore_evidence' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`backup_restore_evidence`
UNION ALL
SELECT 'sif_dev.billing_profile_history' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`billing_profile_history`
UNION ALL
SELECT 'sif_dev.capacity_reservation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`capacity_reservation`
UNION ALL
SELECT 'sif_dev.commercial_course_invoice_coverage' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`commercial_course_invoice_coverage`
UNION ALL
SELECT 'sif_dev.commercial_entitlement' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`commercial_entitlement`
UNION ALL
SELECT 'sif_dev.commercial_entitlement_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`commercial_entitlement_event`
UNION ALL
SELECT 'sif_dev.commercial_operation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`commercial_operation`
UNION ALL
SELECT 'sif_dev.commercial_operation_line' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`commercial_operation_line`
UNION ALL
SELECT 'sif_dev.commercial_operation_line_recipient' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`commercial_operation_line_recipient`
UNION ALL
SELECT 'sif_dev.commercial_operation_party' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`commercial_operation_party`
UNION ALL
SELECT 'sif_dev.communication_consent' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`communication_consent`
UNION ALL
SELECT 'sif_dev.communication_consent_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`communication_consent_event`
UNION ALL
SELECT 'sif_dev.course_change_economic_movement' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`course_change_economic_movement`
UNION ALL
SELECT 'sif_dev.course_change_enrollment_lock' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`course_change_enrollment_lock`
UNION ALL
SELECT 'sif_dev.course_change_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`course_change_event`
UNION ALL
SELECT 'sif_dev.course_change_event_legacy_20260915' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`course_change_event_legacy_20260915`
UNION ALL
SELECT 'sif_dev.course_change_fiscal_effect' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`course_change_fiscal_effect`
UNION ALL
SELECT 'sif_dev.course_change_phase_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`course_change_phase_event`
UNION ALL
SELECT 'sif_dev.course_payment_fiscal_allocation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`course_payment_fiscal_allocation`
UNION ALL
SELECT 'sif_dev.course_payment_fiscal_link' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`course_payment_fiscal_link`
UNION ALL
SELECT 'sif_dev.credit_balance' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`credit_balance`
UNION ALL
SELECT 'sif_dev.debt_claim_case' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`debt_claim_case`
UNION ALL
SELECT 'sif_dev.debt_claim_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`debt_claim_event`
UNION ALL
SELECT 'sif_dev.discount_evidence' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`discount_evidence`
UNION ALL
SELECT 'sif_dev.discount_evidence_access_grant' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`discount_evidence_access_grant`
UNION ALL
SELECT 'sif_dev.discount_evidence_hold' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`discount_evidence_hold`
UNION ALL
SELECT 'sif_dev.discount_evidence_work' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`discount_evidence_work`
UNION ALL
SELECT 'sif_dev.discount_validation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`discount_validation`
UNION ALL
SELECT 'sif_dev.document_job' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`document_job`
UNION ALL
SELECT 'sif_dev.edition_lifecycle_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`edition_lifecycle_event`
UNION ALL
SELECT 'sif_dev.edition_operation_impact' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`edition_operation_impact`
UNION ALL
SELECT 'sif_dev.electronic_invoice_delivery' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`electronic_invoice_delivery`
UNION ALL
SELECT 'sif_dev.enrollment_cancellation_case' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`enrollment_cancellation_case`
UNION ALL
SELECT 'sif_dev.enrollment_cancellation_case_revision' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`enrollment_cancellation_case_revision`
UNION ALL
SELECT 'sif_dev.enrollment_cancellation_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`enrollment_cancellation_event`
UNION ALL
SELECT 'sif_dev.enrollment_fund_movement' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`enrollment_fund_movement`
UNION ALL
SELECT 'sif_dev.enrollment_fund_movement_provenance' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`enrollment_fund_movement_provenance`
UNION ALL
SELECT 'sif_dev.enrollment_import_item' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`enrollment_import_item`
UNION ALL
SELECT 'sif_dev.enrollment_import_run' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`enrollment_import_run`
UNION ALL
SELECT 'sif_dev.enrollment_payment_flow_lock' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`enrollment_payment_flow_lock`
UNION ALL
SELECT 'sif_dev.errors_verifactu' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`errors_verifactu`
UNION ALL
SELECT 'sif_dev.external_identity_link' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`external_identity_link`
UNION ALL
SELECT 'sif_dev.fact_relation_maintenance_command' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fact_relation_maintenance_command`
UNION ALL
SELECT 'sif_dev.fact_rels' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fact_rels`
UNION ALL
SELECT 'sif_dev.fact_rels_context' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fact_rels_context`
UNION ALL
SELECT 'sif_dev.factura' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`factura`
UNION ALL
SELECT 'sif_dev.factura_documents' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`factura_documents`
UNION ALL
SELECT 'sif_dev.factura_linia' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`factura_linia`
UNION ALL
SELECT 'sif_dev.factura_rectificacio' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`factura_rectificacio`
UNION ALL
SELECT 'sif_dev.factura_registre_control' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`factura_registre_control`
UNION ALL
SELECT 'sif_dev.factura_registres' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`factura_registres`
UNION ALL
SELECT 'sif_dev.fiscal_audit_grant' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fiscal_audit_grant`
UNION ALL
SELECT 'sif_dev.fiscal_audit_grant_invoice' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fiscal_audit_grant_invoice`
UNION ALL
SELECT 'sif_dev.fiscal_chain_state' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fiscal_chain_state`
UNION ALL
SELECT 'sif_dev.fiscal_document_access' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fiscal_document_access`
UNION ALL
SELECT 'sif_dev.fiscal_document_access_grant' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fiscal_document_access_grant`
UNION ALL
SELECT 'sif_dev.fiscal_document_identity_binding' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fiscal_document_identity_binding`
UNION ALL
SELECT 'sif_dev.fiscal_export' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fiscal_export`
UNION ALL
SELECT 'sif_dev.fiscal_export_access' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fiscal_export_access`
UNION ALL
SELECT 'sif_dev.fiscal_queue' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fiscal_queue`
UNION ALL
SELECT 'sif_dev.fiscal_sequence' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`fiscal_sequence`
UNION ALL
SELECT 'sif_dev.group_school_payer_assumption' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`group_school_payer_assumption`
UNION ALL
SELECT 'sif_dev.historical_invoice_coexistence_hold' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`historical_invoice_coexistence_hold`
UNION ALL
SELECT 'sif_dev.historical_invoice_legacy_coverage' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`historical_invoice_legacy_coverage`
UNION ALL
SELECT 'sif_dev.identity_conflict_case' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`identity_conflict_case`
UNION ALL
SELECT 'sif_dev.internal_api_request' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`internal_api_request`
UNION ALL
SELECT 'sif_dev.invoice_before_payment_coverage' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`invoice_before_payment_coverage`
UNION ALL
SELECT 'sif_dev.legacy_reconciliation_command' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`legacy_reconciliation_command`
UNION ALL
SELECT 'sif_dev.manual_bank_human_review' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`manual_bank_human_review`
UNION ALL
SELECT 'sif_dev.manual_first_fraction_attested_receipt' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`manual_first_fraction_attested_receipt`
UNION ALL
SELECT 'sif_dev.manual_shared_receipt_payer_source' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`manual_shared_receipt_payer_source`
UNION ALL
SELECT 'sif_dev.master_data_change_request' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`master_data_change_request`
UNION ALL
SELECT 'sif_dev.notification_delivery_attempt' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`notification_delivery_attempt`
UNION ALL
SELECT 'sif_dev.notification_outbox' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`notification_outbox`
UNION ALL
SELECT 'sif_dev.novice_promotion_application' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_promotion_application`
UNION ALL
SELECT 'sif_dev.novice_promotion_application_transfer' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_promotion_application_transfer`
UNION ALL
SELECT 'sif_dev.novice_promotion_code_outbox' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_promotion_code_outbox`
UNION ALL
SELECT 'sif_dev.novice_promotion_derived_application' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_promotion_derived_application`
UNION ALL
SELECT 'sif_dev.novice_promotion_derived_balance' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_promotion_derived_balance`
UNION ALL
SELECT 'sif_dev.novice_promotion_email_challenge' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_promotion_email_challenge`
UNION ALL
SELECT 'sif_dev.novice_promotion_grant' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_promotion_grant`
UNION ALL
SELECT 'sif_dev.novice_promotion_root_refund_recovery' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_promotion_root_refund_recovery`
UNION ALL
SELECT 'sif_dev.novice_promotion_root_refund_review' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_promotion_root_refund_review`
UNION ALL
SELECT 'sif_dev.novice_promotion_verified_recipient' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_promotion_verified_recipient`
UNION ALL
SELECT 'sif_dev.novice_secretary_decision_journal' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`novice_secretary_decision_journal`
UNION ALL
SELECT 'sif_dev.operation_line_invoice_link' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`operation_line_invoice_link`
UNION ALL
SELECT 'sif_dev.operational_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`operational_event`
UNION ALL
SELECT 'sif_dev.payment_action_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`payment_action_event`
UNION ALL
SELECT 'sif_dev.payment_allocation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`payment_allocation`
UNION ALL
SELECT 'sif_dev.payment_external_receipt_claim' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`payment_external_receipt_claim`
UNION ALL
SELECT 'sif_dev.payment_link' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`payment_link`
UNION ALL
SELECT 'sif_dev.payment_link_source_block' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`payment_link_source_block`
UNION ALL
SELECT 'sif_dev.payment_transaction' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`payment_transaction`
UNION ALL
SELECT 'sif_dev.personal_data_change_request' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`personal_data_change_request`
UNION ALL
SELECT 'sif_dev.reconciliation_item' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`reconciliation_item`
UNION ALL
SELECT 'sif_dev.reconciliation_run' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`reconciliation_run`
UNION ALL
SELECT 'sif_dev.redsys_callback_queue' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`redsys_callback_queue`
UNION ALL
SELECT 'sif_dev.redsys_course_balance_lock' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`redsys_course_balance_lock`
UNION ALL
SELECT 'sif_dev.redsys_notifications' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`redsys_notifications`
UNION ALL
SELECT 'sif_dev.redsys_payment_intent' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`redsys_payment_intent`
UNION ALL
SELECT 'sif_dev.redsys_payment_intent_revocation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`redsys_payment_intent_revocation`
UNION ALL
SELECT 'sif_dev.redsys_signed_callback_evidence' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`redsys_signed_callback_evidence`
UNION ALL
SELECT 'sif_dev.redsys_verified_intent_retirement' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`redsys_verified_intent_retirement`
UNION ALL
SELECT 'sif_dev.shared_receipt_fund_ownership' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`shared_receipt_fund_ownership`
UNION ALL
SELECT 'sif_dev.shared_receipt_verified_owner' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`shared_receipt_verified_owner`
UNION ALL
SELECT 'sif_dev.shared_recipient_payment_request' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`shared_recipient_payment_request`
UNION ALL
SELECT 'sif_dev.sif_audit_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_audit_event`
UNION ALL
SELECT 'sif_dev.sif_dashboard_alert_rule' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_dashboard_alert_rule`
UNION ALL
SELECT 'sif_dev.sif_dashboard_user_preference' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_dashboard_user_preference`
UNION ALL
SELECT 'sif_dev.sif_declaration' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_declaration`
UNION ALL
SELECT 'sif_dev.sif_incident_action' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_incident_action`
UNION ALL
SELECT 'sif_dev.sif_incident_atomic_command' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_incident_atomic_command`
UNION ALL
SELECT 'sif_dev.sif_incident_command_actor' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_incident_command_actor`
UNION ALL
SELECT 'sif_dev.sif_incident_command_binding' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_incident_command_binding`
UNION ALL
SELECT 'sif_dev.sif_legacy_summary_projection' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_legacy_summary_projection`
UNION ALL
SELECT 'sif_dev.sif_legacy_summary_projection_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_legacy_summary_projection_event`
UNION ALL
SELECT 'sif_dev.sif_legacy_summary_projection_item' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_legacy_summary_projection_item`
UNION ALL
SELECT 'sif_dev.sif_legacy_summary_revision' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_legacy_summary_revision`
UNION ALL
SELECT 'sif_dev.sif_panel_notification' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_panel_notification`
UNION ALL
SELECT 'sif_dev.sif_panel_notification_target' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_panel_notification_target`
UNION ALL
SELECT 'sif_dev.sif_panel_notification_user_state' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_panel_notification_user_state`
UNION ALL
SELECT 'sif_dev.sif_schema_migration' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_schema_migration`
UNION ALL
SELECT 'sif_dev.sif_seed_migration' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_seed_migration`
UNION ALL
SELECT 'sif_dev.sif_version' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_version`
UNION ALL
SELECT 'sif_dev.sif_version_activation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_version_activation`
UNION ALL
SELECT 'sif_dev.sif_version_state' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`sif_version_state`
UNION ALL
SELECT 'sif_dev.uc020b_operation_request_grant' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc020b_operation_request_grant`
UNION ALL
SELECT 'sif_dev.uc023_fiscal_approval' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc023_fiscal_approval`
UNION ALL
SELECT 'sif_dev.uc090_canonical_outcome' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_canonical_outcome`
UNION ALL
SELECT 'sif_dev.uc090_family_contract_scope' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_contract_scope`
UNION ALL
SELECT 'sif_dev.uc090_family_fiscal_allocation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_fiscal_allocation`
UNION ALL
SELECT 'sif_dev.uc090_family_notification_contact' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_notification_contact`
UNION ALL
SELECT 'sif_dev.uc090_family_notification_outbox' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_notification_outbox`
UNION ALL
SELECT 'sif_dev.uc090_family_notification_reconciliation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_notification_reconciliation`
UNION ALL
SELECT 'sif_dev.uc090_family_payer_allocation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_payer_allocation`
UNION ALL
SELECT 'sif_dev.uc090_family_payer_case' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_payer_case`
UNION ALL
SELECT 'sif_dev.uc090_family_payer_consent' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_payer_consent`
UNION ALL
SELECT 'sif_dev.uc090_family_payer_lot_reservation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_payer_lot_reservation`
UNION ALL
SELECT 'sif_dev.uc090_family_refund_attestation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_refund_attestation`
UNION ALL
SELECT 'sif_dev.uc090_family_settlement_outcome' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_family_settlement_outcome`
UNION ALL
SELECT 'sif_dev.uc090_grant_intake_link' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_grant_intake_link`
UNION ALL
SELECT 'sif_dev.uc090_late_discount_choice' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_late_discount_choice`
UNION ALL
SELECT 'sif_dev.uc090_notification_outbox' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_notification_outbox`
UNION ALL
SELECT 'sif_dev.uc090_payer_consent' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_payer_consent`
UNION ALL
SELECT 'sif_dev.uc090_payer_context' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_payer_context`
UNION ALL
SELECT 'sif_dev.uc090_payer_mandate' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_payer_mandate`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_approved_price' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_approved_price`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_commercial_approval' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_commercial_approval`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_coverage' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_coverage`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_price_authority' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_price_authority`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_proof_attachment' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_proof_attachment`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_proof_decision' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_proof_decision`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_proof_upload' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_proof_upload`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_request' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_request`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_reviewed_proof' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_reviewed_proof`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_reviewer_grant' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_reviewer_grant`
UNION ALL
SELECT 'sif_dev.uc090_postpayment_rule_registry' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_postpayment_rule_registry`
UNION ALL
SELECT 'sif_dev.uc090_refund_attested_confirmation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`uc090_refund_attested_confirmation`
UNION ALL
SELECT 'sif_dev.usoc_financing_case' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`usoc_financing_case`
UNION ALL
SELECT 'sif_dev.usoc_lifecycle_execution' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`usoc_lifecycle_execution`
UNION ALL
SELECT 'sif_dev.usoc_validation_decision' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`usoc_validation_decision`
UNION ALL
SELECT 'sif_dev.web_invoice_relation_outbox' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`web_invoice_relation_outbox`
UNION ALL
SELECT 'sif_dev.web_invoice_relation_projection_event' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`web_invoice_relation_projection_event`
UNION ALL
SELECT 'sif_dev.withdrawn_course_debt_authorization' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`withdrawn_course_debt_authorization`
UNION ALL
SELECT 'sif_dev.withdrawn_course_debt_link_cancellation' AS target_table, COUNT(*) AS row_count FROM `sif_dev`.`withdrawn_course_debt_link_cancellation`;
