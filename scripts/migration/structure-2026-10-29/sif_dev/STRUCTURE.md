# SIF: canvis estructurals pendents del dump

88 fitxers canònics pendents: 59 amb assaig additiu en un esquema buit de laboratori; 29 amb revisió separada. Tot aquest paquet és SOURCE ONLY. Cap fitxer s'ha d'importar directament.

Els objectes següents provenen de tot el SQL pendent, inclosos els fitxers mixtos. `Absent al dump` no significa que continuï absent després de migracions anteriors de la mateixa sèrie. La presència d'una columna tampoc acredita tipus, índexs, FK o CHECK correctes.

| Pas | Fitxer | Grup | Taules definides o alterades | Columnes declarades absents al dump |
| --- | --- | --- | --- | --- |
| 1 | `2026_10_02_000033_allow_usoc_course_change_execution.sql` | 29 revisió | usoc_lifecycle_execution | — |
| 2 | `2026_10_04_000001_harden_uc010_version_governance.sql` | 29 revisió | sif_version, sif_version_activation | — |
| 3 | `2026_10_04_000002_harden_uc010_singleton_state.sql` | 29 revisió | sif_version_state | — |
| 4 | `2026_10_04_000033_serialize_usoc_validation_by_inscription.sql` | 59 additius | usoc_validation_decision | usoc_validation_decision: ACTIVE_ID_INSC |
| 5 | `2026_10_08_000001_add_aeat_attempt_release_id.sql` | 59 additius | aeat_submission_attempt | aeat_submission_attempt: RELEASE_ID |
| 6 | `2026_10_08_000001_add_debt_claim_case.sql` | 59 additius | debt_claim_case, debt_claim_event | debt_claim_case: UUID_CASE, OPEN_CASE_KEY, SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, PAYER_TYPE, PAYER_KEY_HASH, STATE, CURRENT_STAGE, POLICY_VERSION, REASON_CODE, CORRELATION_ID, LAST_NOTICE_AT, NEXT_ACTION_AT, ACTOR_ID, ACTOR_ROLES, LOCK_VERSION, CREATED_AT, UPDATED_AT, CLOSED_AT; debt_claim_event: UUID_EVENT, UUID_CASE, IDEMPOTENCY_KEY, REQUEST_ID, EVENT_TYPE, STAGE, RESULT, PAYLOAD_HASH, PAYLOAD_JSON, RESULT_JSON, ACTOR_ID, ACTOR_ROLE, SOURCE_CHANNEL, CORRELATION_ID, OCCURRED_AT, COMPLETED_AT, RECORDED_AT |
| 7 | `2026_10_08_000001_guard_active_usoc_course_change.sql` | 59 additius | usoc_lifecycle_execution | usoc_lifecycle_execution: ACTIVE_COURSE_CHANGE_KEY |
| 8 | `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` | 29 revisió | historical_invoice_legacy_coverage | historical_invoice_legacy_coverage: ID, SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, IDEMPOTENCY_KEY, CREATED_AT |
| 9 | `2026_10_08_000001_harden_uc010_declaration_immutability.sql` | 29 revisió | triggers / SQL dinàmic: veure font | — |
| 10 | `2026_10_08_000002_add_notification_cancellation.sql` | 59 additius | notification_outbox | notification_outbox: CANCELLED_AT, CANCEL_REASON |
| 11 | `2026_10_08_000002_harden_uc010_single_activation.sql` | 59 additius | sif_version_activation | — |
| 12 | `2026_10_08_000003_normalize_uc010_declaration_status.sql` | 29 revisió | sif_declaration | — |
| 13 | `2026_10_08_000004_harden_uc010_state_pointer.sql` | 29 revisió | triggers / SQL dinàmic: veure font | — |
| 14 | `2026_10_08_000005_harden_uc010_version_state_machine.sql` | 29 revisió | triggers / SQL dinàmic: veure font | — |
| 15 | `2026_10_08_000006_harden_uc010_authoritative_inserts.sql` | 29 revisió | triggers / SQL dinàmic: veure font | — |
| 16 | `2026_10_08_000007_harden_uc010_authoritative_clock.sql` | 29 revisió | triggers / SQL dinàmic: veure font | — |
| 17 | `2026_10_08_000008_add_seed_migration_ledger.sql` | 59 additius | sif_seed_migration | sif_seed_migration: SEED_FILE, SHA256, APPLIED_AT |
| 18 | `2026_10_08_000009_harden_uc010_state_lock_version.sql` | 29 revisió | triggers / SQL dinàmic: veure font | — |
| 19 | `2026_10_08_000010_harden_uc010_activation_chain.sql` | 29 revisió | triggers / SQL dinàmic: veure font | — |
| 20 | `2026_10_08_000011_normalize_uc010_legacy_active_lock.sql` | 29 revisió | triggers / SQL dinàmic: veure font | — |
| 21 | `2026_10_08_000012_harden_uc010_activation_trace_immutability.sql` | 29 revisió | triggers / SQL dinàmic: veure font | — |
| 22 | `2026_10_09_000038_add_novice_secretary_decision_journal.sql` | 59 additius | novice_secretary_decision_journal | novice_secretary_decision_journal: UUID_JOURNAL, REQUEST_ID, UUID_OPERATION, ID_INSC, DESIRED_VALIDAT, ACTOR_ID, REQUEST_FINGERPRINT, STATE, LEGACY_OBSERVED_VALIDAT, SIF_OBSERVED_DECISION, STUDENT_UUID_NOTIFICATION, SECRETARY_UUID_NOTIFICATION, REVIEW_REASON, REQUESTED_AT, LEGACY_CONFIRMED_AT, SIF_CONFIRMED_AT, OUTBOX_CONFIRMED_AT, LAST_CHECKED_AT |
| 23 | `2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql` | 29 revisió | novice_secretary_decision_journal | novice_secretary_decision_journal: STUDENT_RECIPIENT_HASH, SECRETARY_RECIPIENT_HASH |
| 24 | `2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql` | 29 revisió | novice_secretary_decision_journal | — |
| 25 | `2026_10_11_000001_add_sif_panel_dashboard.sql` | 29 revisió | sif_dashboard_alert_rule, sif_dashboard_user_preference, sif_panel_notification, sif_panel_notification_target, sif_panel_notification_user_state | — |
| 26 | `2026_10_11_000001_index_uc074_approval_lookup.sql` | 59 additius | sif_audit_event | — |
| 27 | `2026_10_11_000002_add_commercial_course_invoice_coverage.sql` | 59 additius | commercial_course_invoice_coverage | commercial_course_invoice_coverage: UUID_FACTURA, UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, COVERED_AMOUNT, ISSUANCE_KEY, BILLING_NIF_CIF, CREATED_AT |
| 28 | `2026_10_11_000002_add_redsys_course_balance_lock.sql` | 59 additius | redsys_course_balance_lock | redsys_course_balance_lock: ID_INSC, IDPAG, CONTRACT_TOTAL, CREATED_AT |
| 29 | `2026_10_11_000002_course_redsys_fiscal_links.sql` | 59 additius | course_payment_fiscal_link | course_payment_fiscal_link: DS_ORDER, ID_INSC, IDPAG, UUID_FACTURA, UUID_PAYMENT, IMPORT, TOTAL_CONTRACTE, FISCAL_TYPE, CREATED_AT |
| 30 | `2026_10_11_000003_course_receipt_invoice_allocations.sql` | 59 additius | course_payment_fiscal_allocation | course_payment_fiscal_allocation: DS_ORDER, UUID_FACTURA, IMPORT_ASSIGNAT, FISCAL_TYPE |
| 31 | `2026_10_12_000005_shared_receipt_fund_ownership.sql` | 59 additius | shared_receipt_fund_ownership | shared_receipt_fund_ownership: UUID_MOVEMENT, UUID_PAYMENT, SOURCE_TYPE, PAYER_TYPE, PAYER_REF, FUND_OWNER_TYPE, FUND_OWNER_REF, OWNERSHIP_BASIS, EVIDENCE_REF, CREATED_AT |
| 32 | `2026_10_12_000006_create_enrollment_payment_flow_lock.sql` | 59 additius | enrollment_payment_flow_lock | enrollment_payment_flow_lock: SOURCE_TYPE, SOURCE_ID, CREATED_AT, UPDATED_AT |
| 33 | `2026_10_12_000007_shared_verified_receipt_owner.sql` | 59 additius | shared_receipt_verified_owner | shared_receipt_verified_owner: DS_ORDER, UUID_OPERATION, IDPAG, ID_INSC, PAYER_TYPE, PAYER_REF, OWNER_TYPE, OWNER_REF, OWNERSHIP_BASIS, EVIDENCE_SOURCE, EVIDENCE_REF, VERIFIED_BY, VERIFIED_AT |
| 34 | `2026_10_12_000008_manual_shared_receipt_payer_source.sql` | 59 additius | manual_shared_receipt_payer_source | manual_shared_receipt_payer_source: RECEIPT_TYPE, RECEIPT_ID, SOURCE_TYPE, UUID_OPERATION, IDPAG, PAYER_TYPE, PAYER_REF, RECORDED_BY, RECORDED_AT |
| 35 | `2026_10_12_000010_add_redsys_intent_revocation.sql` | 59 additius | redsys_payment_intent_revocation | redsys_payment_intent_revocation: UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID, REASON_CODE, ACTOR_ID, REVOKED_AT |
| 36 | `2026_10_12_000011_add_payment_link_source_block.sql` | 59 additius | payment_link_source_block | payment_link_source_block: ID, SOURCE_TYPE, SOURCE_ID, IDPAG, REASON_CODE, ACTOR_ID, BLOCKED_AT |
| 37 | `2026_10_12_000012_add_withdrawn_course_debt_authorization.sql` | 59 additius | withdrawn_course_debt_authorization | withdrawn_course_debt_authorization: UUID_AUTH, ID_INSC, IDPAG, UUID_FACTURA, AMOUNT, SNAPSHOT_SHA256, STATE, ACTOR_ID, CREATED_AT, UPDATED_AT, ACTIVE_ID_INSC |
| 38 | `2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql` | 29 revisió | withdrawn_course_debt_authorization | withdrawn_course_debt_authorization: LINK_TOKEN_SHA256, LINK_EXPIRES_AT, UUID_INTENT, DS_ORDER, BILLING_SNAPSHOT_HASH, PAYER_SNAPSHOT_JSON; withdrawn_course_debt_authorization: ACTIVE_ID_INSC |
| 39 | `2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql` | 59 additius | withdrawn_course_debt_link_cancellation | withdrawn_course_debt_link_cancellation: UUID_AUTH, ACTOR_ID, REASON_CODE, CANCELLED_AT |
| 40 | `2026_10_12_000015_group_school_payer_assumption.sql` | 59 additius | group_school_payer_assumption | group_school_payer_assumption: UUID_OPERATION, IDPAG, SCHOOL_PARTY_REF, AUTHORIZATION_REF, AUTHORIZED_ACTOR, EVIDENCE_SHA256, DECISION_VERSION, FISCAL_RECIPIENT_MODE, ORIGINAL_SNAPSHOT_SHA256, ORIGINAL_FAMILY_SHA256, ASSUMED_OUTSTANDING, HISTORIC_CONFIRMED_CHARGES, PARTICIPANTS_JSON, STATUS, COMMITTED_AT |
| 41 | `2026_10_12_000016_group_school_administrative_evidence.sql` | 29 revisió | group_school_payer_assumption | group_school_payer_assumption: ADMINISTRATIVE_DECISION_JSON |
| 42 | `2026_10_14_000000_prepare_web_invoice_relation_outbox.sql` | 59 additius | web_invoice_relation_outbox, web_invoice_relation_projection_event | web_invoice_relation_outbox: UUID_FACTURA, STATUS, ATTEMPTS, NEXT_ATTEMPT_AT, LEASE_TOKEN, LEASE_UNTIL, LAST_CODE, CREATED_AT, UPDATED_AT; web_invoice_relation_projection_event: ID, UUID_FACTURA, LEASE_TOKEN, ATTEMPT, RESULT_STATUS, RESULT_CODE, CREATED_AT |
| 43 | `2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql` | 59 additius | triggers / SQL dinàmic: veure font | — |
| 44 | `2026_10_14_000001_add_redsys_signed_callback_evidence.sql` | 59 additius | redsys_signed_callback_evidence | redsys_signed_callback_evidence: ID, DS_ORDER, PAYLOAD_HASH, IMPORT, RESPONSE_CODE, SIGNATURE_VERSION, SIGNED_PAYLOAD_JSON, STATUS, CREATED_AT |
| 45 | `2026_10_14_000001_add_web_invoice_relation_outbox.sql` | 59 additius | web_invoice_relation_outbox, web_invoice_relation_projection_event | web_invoice_relation_outbox: UUID_FACTURA, STATUS, ATTEMPTS, NEXT_ATTEMPT_AT, LEASE_TOKEN, LEASE_UNTIL, LAST_CODE, CREATED_AT, UPDATED_AT; web_invoice_relation_projection_event: ID, UUID_FACTURA, LEASE_TOKEN, ATTEMPT, RESULT_STATUS, RESULT_CODE, CREATED_AT |
| 46 | `2026_10_16_000001_add_verified_course_intent_retirement.sql` | 59 additius | redsys_verified_intent_retirement | redsys_verified_intent_retirement: UUID_INTENT, DS_ORDER, UUID_OPERATION, IDPAG, SOURCE_TYPE, SOURCE_ID, SNAPSHOT_SHA256, BANK_REFERENCE, BANK_EVIDENCE_SHA256, BANK_VERIFIED_AT, VERIFIED_BY, CREATED_AT |
| 47 | `2026_10_16_000044_add_fact_relation_maintenance_commands.sql` | 59 additius | fact_relation_maintenance_command | fact_relation_maintenance_command: UUID_ITEM, UUID_RUN, KEY_HASH, UUID_FACTURA, INPUT_HASH, INTENT_JSON, STATUS, RESULT_JSON, CREATED_AT, FINISHED_AT |
| 48 | `2026_10_16_000047_add_legacy_summary_projection_journal.sql` | 59 additius | sif_legacy_summary_projection, sif_legacy_summary_projection_event, sif_legacy_summary_projection_item | sif_legacy_summary_projection: PROJECTION_KEY, UUID_FACTURA, UUID_PAYMENT, PAYLOAD_JSON, STATUS, ATTEMPTS, LAST_ERROR_CODE, CREATED_AT, UPDATED_AT; sif_legacy_summary_projection_item: PROJECTION_KEY, SOURCE_TYPE, SOURCE_ID, RESULT, LAST_ERROR_CODE, UPDATED_AT; sif_legacy_summary_projection_event: ID, PROJECTION_KEY, ACTION, ACTOR_ID, REASON_CODE, OUTCOMES_JSON, CREATED_AT |
| 49 | `2026_10_16_000048_add_legacy_summary_revisions.sql` | 29 revisió | sif_legacy_summary_projection, sif_legacy_summary_revision | sif_legacy_summary_revision: UUID_FACTURA, VERSION_NO, SNAPSHOT_HASH, LAST_CHECKED_AT; sif_legacy_summary_projection: SUPERSEDED_BY |
| 50 | `2026_10_16_000116_add_discount_evidence_review_work.sql` | 59 additius | discount_evidence_access_grant, discount_evidence_hold, discount_evidence_work | discount_evidence_access_grant: UUID_VALIDATION, ACTOR_ID, ACTION_CODE, GRANTED_BY, EXPIRES_AT, REVOKED_AT, CREATED_AT; discount_evidence_work: REQUEST_ID, WORK_KIND, UUID_VALIDATION, UUID_EVIDENCE, ACTOR_ID, PAYLOAD_HASH, PAYLOAD_JSON, STATUS, COMPLETED_AT, CREATED_AT; discount_evidence_hold: UUID_EVIDENCE, PLACED_BY, REASON_CODE, RELEASED_AT, CREATED_AT |
| 51 | `2026_10_17_000020_uc020b_operation_request_grant.sql` | 59 additius | uc020b_operation_request_grant | uc020b_operation_request_grant: UUID_OPERATION, SUBJECT_PARTY_KEY, ACTOR_ID, ACTION_CODE, GRANTED_BY, EXPIRES_AT, REVOKED_AT, CREATED_AT |
| 52 | `2026_10_23_000001_uc023_independent_attested_receipt.sql` | 59 additius | manual_first_fraction_attested_receipt | manual_first_fraction_attested_receipt: EVIDENCE_ID, VERSION, KEY_ID, ENVIRONMENT, STATUS, PROVENANCE, UUID_OPERATION, ID_INSC, IDPAG, RECEIPT_REFERENCE, METHOD, SOURCE_CHANNEL, AMOUNT, MOVEMENT_DATE, BANK_NAME, EVIDENCE_SHA256, VERIFIED_BY, VERIFIED_AT, ATTESTATION_MAC, EXTERNAL_SIGNATURE, EXTERNAL_KEY_ID, IMPORTED_BY, IMPORTED_AT |
| 53 | `2026_10_23_000002_uc023_human_bank_review.sql` | 59 additius | manual_bank_human_review | manual_bank_human_review: UUID_REVIEW, REVIEW_KEY, COMMAND_ID, BANK_NAME, BANK_ACCOUNT_CODE, BANK_REFERENCE, AMOUNT, MOVEMENT_DATE, UUID_OPERATION, ID_INSC, IDPAG, ACTOR_ID, ACTOR_ROLE, REVIEW_KIND, DOCUMENT_SHA256, FACTS_SHA256, FACTS_JSON, REVIEWED_AT |
| 54 | `2026_10_24_000001_uc023_fiscal_approval.sql` | 59 additius | uc023_fiscal_approval | uc023_fiscal_approval: UUID_OPERATION, ID_INSC, IDPAG, RECEIPT_AMOUNT, STATUS, SNAPSHOT_JSON, SNAPSHOT_HASH, ACTOR_ID, ACTOR_ROLE, APPROVAL_SOURCE, REQUEST_ID, APPROVED_AT |
| 55 | `2026_10_24_000090_uc090_late_discount_customer_choice.sql` | 59 additius | uc090_late_discount_choice | uc090_late_discount_choice: CASE_ID, SOURCE_REF, PAYER_PARTY_KEY, SOURCE_FINGERPRINT, AVAILABLE_SURPLUS_CENTS, STATUS, CHOICE_OPTION, CHOICE_REQUEST_ID, CHOICE_ACTOR_ID, CHOICE_PAYLOAD_HASH, CHOICE_EVIDENCE_REF, CHOICE_EVIDENCE_HASH, CHOICE_AT, CREATED_AT |
| 56 | `2026_10_26_000001_add_atomic_incident_commands.sql` | 59 additius | sif_incident_atomic_command, sif_incident_command_actor, sif_incident_command_binding | sif_incident_command_actor: ACTOR_ID; sif_incident_atomic_command: ID, UUID_COMMAND, ACTOR_ID, COMMAND_TYPE, REQUESTED_INCIDENT_ID, INCIDENT_ID, IDEMPOTENCY_KEY, CORRELATION_ID, REQUEST_VERSION, REQUEST_HASH, STATE, ATTEMPT_NONCE, ATTEMPTED_AT, COMPLETED_AT, CANCEL_CODE, CANCELLED_AT, CREATED_AT; sif_incident_command_binding: UUID_COMMAND, ACTION_ID, INCIDENT_ID, REQUEST_VERSION, REQUEST_HASH, JOURNAL_KEY, CREATED_AT |
| 57 | `2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql` | 59 additius | enrollment_fund_movement | enrollment_fund_movement: SOURCE_UUID_FACTURA, DESTINATION_UUID_FACTURA |
| 58 | `2026_10_26_000002_uc087_academic_participant_capacity.sql` | 29 revisió | commercial_operation_party | NIF_CIF: ampliar VARCHAR fins a mínim30 preservant metadades |
| 59 | `2026_10_26_000090_uc090_postpay_commercial_approval.sql` | 59 additius | uc090_postpayment_commercial_approval | uc090_postpayment_commercial_approval: APPROVAL_ID, REQUEST_ID, SOURCE_REF, ID_INSC, IDPAG, UUID_PAYMENT, LINE_REF, RULE_REF, RULE_VERSION, REASON_CODE, APPROVED_BY, APPROVED_AT, ORIGINAL_QUOTE_HASH, EVIDENCE_REF, EVIDENCE_HASH, SOURCE_SNAPSHOT_HASH, BEFORE_NET_CENTS, AFTER_NET_CENTS, CANDIDATE_REDUCTION_CENTS, SNAPSHOT_HASH, STATUS, CREATED_AT |
| 60 | `2026_10_26_000091_uc090_postpay_coverage.sql` | 59 additius | uc090_postpayment_coverage | uc090_postpayment_coverage: APPROVAL_ID, APPROVAL_SNAPSHOT_HASH, CONTRACT_VERSION, SNAPSHOT_JSON, SNAPSHOT_HASH, CAPTURED_AT |
| 61 | `2026_10_26_000092_uc090_canonical_outcome.sql` | 59 additius | uc090_canonical_outcome | uc090_canonical_outcome: CASE_ID, SETTLEMENT_REQUEST_ID, CHOICE_REQUEST_ID, CHOICE_PAYLOAD_HASH, SOURCE_FINGERPRINT, PAYER_PARTY_KEY, CHOICE_OPTION, AMOUNT_CENTS, CERTIFICATE_HASH, CERTIFICATE_JSON, STATUS, CREATED_AT |
| 62 | `2026_10_27_000001_add_legacy_reconciliation_commands.sql` | 59 additius | legacy_reconciliation_command | legacy_reconciliation_command: COMMAND_KEY, UUID_ITEM, ACTION, INPUT_HASH, EXPECTED_HASH, ACTOR_ID, REQUEST_ID, CORRELATION_ID, REASON_CODE, STATUS, RESULT_JSON, CREATED_AT, UPDATED_AT |
| 63 | `2026_10_27_000001_add_recipient_scoped_checkout.sql` | 59 additius | commercial_operation_line_recipient, shared_recipient_payment_request | commercial_operation_line_recipient: UUID_LINE, UUID_OPERATION, PARTY_KEY, PARTY_ROLE, CONSENT_SHA256, CREATED_AT; shared_recipient_payment_request: REQUEST_KEY, REQUEST_SHA256, UUID_OPERATION, UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, RECIPIENT_KEY, AMOUNT, SNAPSHOT_SHA256, STATUS, UUID_PAYMENT, RESULT_JSON, CREATED_AT, SETTLED_AT |
| 64 | `2026_10_27_000080_external_fiscal_document_grants.sql` | 59 additius | fiscal_document_access_grant, fiscal_document_identity_binding | fiscal_document_identity_binding: IDENTITY_BINDING_ID, PROVIDER, PROVIDER_ORIGIN, PROVIDER_SUBJECT_ID, SUBJECT_TYPE, SUBJECT_ID, VERIFIED_RECIPIENT_NIF, REPRESENTED_ENTITY_ID, VERIFIED_REPRESENTED_ENTITY_NIF, STATUS, EVIDENCE_ID, VERIFIED_BY, VALID_UNTIL, REVOKED_AT, CREATED_AT; fiscal_document_access_grant: UUID_GRANT, TOKEN_HASH, FACTURA_DOCUMENT_ID, UUID_FACTURA, RECIPIENT_NIF_HASH, SUBJECT_TYPE, SUBJECT_ID, IDENTITY_BINDING_ID, REPRESENTED_ENTITY_ID, STATUS, EXPIRES_AT, REVOKED_AT, REVOKED_BY, LAST_ACCESSED_AT, LAST_ACCESS_ID, ISSUED_BY, ISSUANCE_EVIDENCE_ID, CREATED_AT |
| 65 | `2026_10_27_000093_uc090_postpayment_request.sql` | 59 additius | uc090_postpayment_request | uc090_postpayment_request: REQUEST_ID, SOURCE_REF, ID_INSC, IDPAG, UUID_PAYMENT, REQUESTED_DISCOUNT_TYPE, CREATED_BY, SOURCE_HASH, REQUEST_HASH, SOURCE_SNAPSHOT_JSON, STATUS, CREATED_AT |
| 66 | `2026_10_27_000094_uc090_grant_intake_link.sql` | 59 additius | uc090_grant_intake_link | uc090_grant_intake_link: APPROVAL_ID, REQUEST_ID, INTAKE_SOURCE_HASH, APPROVAL_SNAPSHOT_HASH, STATUS, CREATED_AT |
| 67 | `2026_10_27_000095_uc090_commercial_authorities.sql` | 59 additius | uc090_postpayment_reviewer_grant, uc090_postpayment_rule_registry | uc090_postpayment_reviewer_grant: REQUEST_ID, ACTOR_ID, ACTION_CODE, GRANTED_BY, EXPIRES_AT, REVOKED_AT, CREATED_AT; uc090_postpayment_rule_registry: DISCOUNT_TYPE, RULE_REF, RULE_VERSION, VALID_FROM, VALID_TO, MAX_RETROACTIVE_DAYS, ALLOWS_STACKING, APPROVED_BY, APPROVED_AT, STATUS, CREATED_AT |
| 68 | `2026_10_27_000096_uc090_approved_price.sql` | 59 additius | uc090_postpayment_approved_price | uc090_postpayment_approved_price: REQUEST_ID, ID_INSC, UUID_PAYMENT, INTAKE_SOURCE_HASH, DISCOUNT_TYPE, RULE_REF, RULE_VERSION, ORIGINAL_QUOTE_HASH, BEFORE_NET_CENTS, REDUCTION_CENTS, AFTER_NET_CENTS, APPROVED_BY, APPROVED_AT, CURRENCY, STATUS, SNAPSHOT_HASH, CREATED_AT |
| 69 | `2026_10_27_000097_uc090_private_review.sql` | 59 additius | uc090_postpayment_reviewed_proof | uc090_postpayment_reviewed_proof: REQUEST_ID, ID_INSC, DISCOUNT_TYPE, RULE_REF, RULE_VERSION, ORIGINAL_QUOTE_HASH, APPROVED_PRICE_HASH, REVIEWER_ID, REVIEWED_AT, REASON_CODE, EVIDENCE_REF, EVIDENCE_HASH, EVIDENCE_SIZE_BYTES, EVIDENCE_MIME, ELIGIBILITY_CONFIRMED, RETROACTIVITY_CONFIRMED, SUBJECT_CONFIRMED, STATUS, SNAPSHOT_HASH, CREATED_AT |
| 70 | `2026_10_27_000098_uc090_price_authority.sql` | 59 additius | uc090_postpayment_price_authority | uc090_postpayment_price_authority: REQUEST_ID, ID_INSC, UUID_PAYMENT, INTAKE_SOURCE_HASH, DISCOUNT_TYPE, RULE_REF, RULE_VERSION, ORIGINAL_QUOTE_HASH, BEFORE_NET_CENTS, AFTER_NET_CENTS, APPROVED_BY, APPROVED_AT, STATUS, SNAPSHOT_HASH, CREATED_AT |
| 71 | `2026_10_27_000099_uc090_postpayment_private_proof.sql` | 59 additius | uc090_postpayment_proof_attachment, uc090_postpayment_proof_decision, uc090_postpayment_proof_upload | uc090_postpayment_proof_upload: REQUEST_ID, UPLOAD_ID, ID_INSC, UUID_PAYMENT, DISCOUNT_TYPE, INTAKE_SOURCE_HASH, EVIDENCE_REF, EVIDENCE_HASH, EVIDENCE_SIZE_BYTES, EVIDENCE_MIME, UPLOADED_BY, STATUS, SNAPSHOT_HASH, CREATED_AT; uc090_postpayment_proof_attachment: REQUEST_ID, ID_INSC, UUID_PAYMENT, DISCOUNT_TYPE, INTAKE_SOURCE_HASH, EVIDENCE_REF, EVIDENCE_HASH, EVIDENCE_SIZE_BYTES, EVIDENCE_MIME, ATTACHED_BY, STATUS, SNAPSHOT_HASH, CREATED_AT; uc090_postpayment_proof_decision: REQUEST_ID, ID_INSC, DISCOUNT_TYPE, RULE_REF, RULE_VERSION, INTAKE_SOURCE_HASH, ATTACHMENT_HASH, APPROVED_PRICE_HASH, ORIGINAL_QUOTE_HASH, REVIEWER_ID, REVIEWED_AT, REASON_CODE, EVIDENCE_HASH, STATUS, SNAPSHOT_HASH, CREATED_AT |
| 72 | `2026_10_27_000100_uc090_notification_outbox.sql` | 59 additius | uc090_notification_outbox | uc090_notification_outbox: EVENT_KEY, CASE_ID, EVENT_TYPE, EVIDENCE_HASH, STATUS, ATTEMPTS, NEXT_ATTEMPT_AT, LEASE_TOKEN, LEASE_UNTIL, LAST_CODE, CREATED_AT, UPDATED_AT |
| 73 | `2026_10_27_000101_uc090_delivery_ack.sql` | 29 revisió | uc090_notification_outbox | uc090_notification_outbox: RECIPIENT_HASH, AUTHORIZATION_HASH, DELIVERY_LEASE_HASH, PROVIDER_ACK_HASH, SENT_AT |
| 74 | `2026_10_27_000102_uc090_payer_consent.sql` | 59 additius | uc090_payer_consent, uc090_payer_context, uc090_payer_mandate | uc090_payer_context: CASE_ID, ID_INSC, CONTEXT_JSON, CONTEXT_HASH, CREATED_AT; uc090_payer_mandate: MANDATE_ID, CASE_ID, IDENTITY_BINDING_ID, IDENTITY_HASH, PAYER_PARTY_KEY, SOURCE_FINGERPRINT, AVAILABLE_SURPLUS_CENTS, RECIPIENT_EMAIL, RECIPIENT_HASH, EVIDENCE_REF, EVIDENCE_HASH, EVIDENCE_SIZE, REVIEWED_BY, REVIEW_STATEMENT, TTL_SECONDS, STATUS, AUTHORIZED_AT, EXPIRES_AT, REVOKED_AT, REVOKED_BY, SNAPSHOT_HASH; uc090_payer_consent: CASE_ID, REQUEST_ID, MANDATE_ID, IDENTITY_BINDING_ID, ACTOR_ID, CHOICE_OPTION, SOURCE_FINGERPRINT, AMOUNT_CENTS, TERMS_VERSION, EVIDENCE_JSON, EVIDENCE_HASH, CREATED_AT |
| 75 | `2026_10_27_000103_uc090_independent_refund.sql` | 59 additius | uc090_refund_attested_confirmation | uc090_refund_attested_confirmation: EVIDENCE_ID, CASE_ID, SETTLEMENT_REQUEST_ID, EXTERNAL_REFERENCE, ENVIRONMENT, KEY_ID, STATUS, EVIDENCE_JSON, EVIDENCE_HASH, EXTERNAL_SIGNATURE, BANK_RECEIPT_SHA256, PAYER_ACCOUNT_PROOF_SHA256, IMPORTED_BY, IMPORTED_AT |
| 76 | `2026_10_27_000104_uc090_refund_review_grant.sql` | 29 revisió | uc090_postpayment_reviewer_grant | — |
| 77 | `2026_10_28_000035_add_fiscal_audit_grants.sql` | 59 additius | fiscal_audit_grant, fiscal_audit_grant_invoice | fiscal_audit_grant: UUID_GRANT, TOKEN_HASH, BENEFICIARY_ACTOR_ID, GRANTED_BY, VALID_FROM, VALID_UNTIL, CAN_EXPORT, REASON, VERSION, REVOKED_AT, REVOKED_BY, REVOKE_REASON, CREATED_AT, CREATE_REQUEST_ID, AUTHORIZATION_DIGEST; fiscal_audit_grant_invoice: UUID_GRANT, UUID_FACTURA |
| 78 | `2026_10_28_000105_uc090_notification_recovery_grant.sql` | 29 revisió | uc090_postpayment_reviewer_grant | — |
| 79 | `2026_10_28_000106_uc090_family_contract_scope.sql` | 59 additius | uc090_family_contract_scope | uc090_family_contract_scope: REQUEST_ID, ID_INSC, INTAKE_SOURCE_HASH, ORIGINAL_QUOTE_HASH, SCOPE_JSON, SCOPE_HASH, CAPTURED_BY, CAPTURED_AT |
| 80 | `2026_10_28_000107_uc090_family_fiscal_allocation.sql` | 29 revisió | uc090_family_fiscal_allocation, uc090_postpayment_reviewer_grant | uc090_family_fiscal_allocation: REQUEST_ID, APPROVAL_ID, ID_INSC, INTAKE_SOURCE_HASH, FAMILY_QUOTE_HASH, GRANT_HASH, PLAN_HASH, PLAN_JSON, APPROVED_BY, STATUS, RECORDED_AT |
| 81 | `2026_10_28_000108_uc090_family_payer_allocation.sql` | 59 additius | uc090_family_payer_allocation | uc090_family_payer_allocation: REQUEST_ID, APPROVAL_ID, ID_INSC, FISCAL_PLAN_HASH, SOURCE_FINGERPRINT, ALLOCATION_HASH, ALLOCATION_JSON, CUSTODY_HASH, REVIEWED_BY, STATUS, RECORDED_AT |
| 82 | `2026_10_28_000109_uc090_family_payer_lot_reservation.sql` | 59 additius | uc090_family_payer_lot_reservation | uc090_family_payer_lot_reservation: UUID_MOVEMENT, REQUEST_ID, APPROVAL_ID, ALLOCATION_HASH, LINE_REF, PAYER_PARTY_KEY, RETURN_CENTS, RESERVATION_HASH, RECORDED_AT |
| 83 | `2026_10_28_000110_uc090_family_payer_consent.sql` | 59 additius | uc090_family_payer_case, uc090_family_payer_consent | uc090_family_payer_case: CASE_ID, REQUEST_ID, APPROVAL_ID, ID_INSC, PAYER_PARTY_KEY, IDENTITY_BINDING_ID, SOURCE_FINGERPRINT, PARENT_ALLOCATION_HASH, PAYER_SLICE_HASH, AMOUNT_CENTS, SNAPSHOT_JSON, SNAPSHOT_HASH, EXPIRES_AT, STATUS, CREATED_AT; uc090_family_payer_consent: CASE_ID, REQUEST_ID, ACTOR_ID, IDENTITY_BINDING_ID, CHOICE_OPTION, SOURCE_FINGERPRINT, AMOUNT_CENTS, EVIDENCE_JSON, EVIDENCE_HASH, CREATED_AT |
| 84 | `2026_10_28_000111_uc090_family_credit_settlement.sql` | 29 revisió | uc090_family_notification_outbox, uc090_family_settlement_outcome, uc090_postpayment_reviewer_grant | uc090_family_settlement_outcome: CASE_ID, SETTLEMENT_REQUEST_ID, CHOICE_OPTION, PLAN_HASH, EFFECT_UUID, CERTIFICATE_JSON, CERTIFICATE_HASH, STATUS, RECORDED_AT; uc090_family_notification_outbox: EVENT_KEY, CASE_ID, EVENT_TYPE, EVIDENCE_HASH, STATUS, ATTEMPTS, LEASE_TOKEN, PROVIDER_ACK_HASH, LAST_ERROR_CODE, CREATED_AT, SENT_AT |
| 85 | `2026_10_28_000112_uc090_family_refund_attestation.sql` | 29 revisió | uc090_family_refund_attestation, uc090_postpayment_reviewer_grant | uc090_family_refund_attestation: EVIDENCE_ID, CASE_ID, SETTLEMENT_REQUEST_ID, EXTERNAL_REFERENCE, ENVIRONMENT, KEY_ID, STATUS, EVIDENCE_JSON, EVIDENCE_HASH, EXTERNAL_SIGNATURE, IMPORTED_BY, RECORDED_AT |
| 86 | `2026_10_28_000113_uc090_family_notification_contact.sql` | 29 revisió | uc090_family_notification_contact, uc090_family_notification_outbox, uc090_postpayment_reviewer_grant | uc090_family_notification_contact: CASE_ID, IDENTITY_BINDING_ID, IDENTITY_HASH, PAYER_PARTY_KEY, VERIFIED_EMAIL, RECIPIENT_HASH, EVIDENCE_REF, EVIDENCE_HASH, EVIDENCE_SIZE, REVIEW_STATEMENT, REVIEWED_BY, STATUS, AUTHORIZED_AT; uc090_family_notification_outbox: RECIPIENT_HASH, AUTHORIZATION_HASH, CLAIMED_AT |
| 87 | `2026_10_28_000114_uc090_family_notification_reconciliation.sql` | 29 revisió | uc090_family_notification_reconciliation, uc090_postpayment_reviewer_grant | uc090_family_notification_reconciliation: EVENT_KEY, CASE_ID, REQUEST_ID, FINGERPRINT, PROVIDER_REF_HASH, PROVIDER_ACK_HASH, EVIDENCE_REF, EVIDENCE_HASH, EVIDENCE_SIZE, REVIEWED_BY, RECORDED_AT |
| 88 | `2026_10_29_000001_reconcile_existing_dashboard_checks.sql` | 59 additius | sif_dashboard_alert_rule, sif_panel_notification, sif_panel_notification_target, sif_panel_notification_user_state | — |

## Els 29 fitxers amb revisió separada

### 2026_10_02_000033_allow_usoc_course_change_execution.sql

Font: `sif/database/migrations/2026_10_02_000033_allow_usoc_course_change_execution.sql`; SHA256 `6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- `usoc_lifecycle_execution`: ALTER_TABLE; columnes declarades cap; restriccions chk_usoc_lifecycle_operation; índexs cap. ALTER amb DROP exclòs íntegrament del SQL exportat.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_04_000001_harden_uc010_version_governance.sql

Font: `sif/database/migrations/2026_10_04_000001_harden_uc010_version_governance.sql`; SHA256 `600454d266ef322ee8b8f36e71a800c45d519e3d6e4ac39ca48d1859ad8c8b92`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP, COLUMNS_ALREADY_EXIST_REQUIRE_PHYSICAL_CONTRACT.

- `sif_version`: ALTER_TABLE; columnes declarades ACTIVE_UNIQUE_GUARD; restriccions chk_sif_version_status_uc010; índexs uq_sif_version_single_active.
- `sif_version_activation`: ALTER_TABLE; columnes declarades cap; restriccions chk_sif_version_activation_status_uc010; índexs cap.
- Triggers només referenciats: trg_sif_version_activation_no_update, trg_sif_version_activation_no_delete.

Fragment SQL exportat: `29_review_fragments/002_2026_10_04_000001_harden_uc010_version_governance.sql` (SOURCE ONLY).

### 2026_10_04_000002_harden_uc010_singleton_state.sql

Font: `sif/database/migrations/2026_10_04_000002_harden_uc010_singleton_state.sql`; SHA256 `704a939f1fec6c4d2ea4dc7972871e4f9daa15b8e2e685312afb770fbea3385a`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- `sif_version_state`: ALTER_TABLE; columnes declarades cap; restriccions chk_sif_version_state_singleton_uc010; índexs cap.
- Triggers només referenciats: trg_sif_version_state_no_delete.

Fragment SQL exportat: `29_review_fragments/003_2026_10_04_000002_harden_uc010_singleton_state.sql` (SOURCE ONLY).

### 2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql

Font: `sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`; SHA256 `04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- `historical_invoice_legacy_coverage`: CREATE_TABLE; columnes declarades ID, SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, IDEMPOTENCY_KEY, CREATED_AT; restriccions chk_historical_invoice_legacy_source_type, chk_historical_invoice_legacy_source_id, fk_historical_invoice_legacy_factura; índexs uq_historical_invoice_legacy_source, uq_historical_invoice_legacy_uuid, uq_historical_invoice_legacy_idempotency.

Fragment SQL exportat: `29_review_fragments/008_2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` (SOURCE ONLY).

### 2026_10_08_000001_harden_uc010_declaration_immutability.sql

Font: `sif/database/migrations/2026_10_08_000001_harden_uc010_declaration_immutability.sql`; SHA256 `70bcc275ed71b714fbc7e56d4cdeee4345acf0bd8b6447d928442aa474af1bac`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- Triggers només referenciats: trg_sif_declaration_no_update, trg_sif_declaration_no_delete.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_08_000003_normalize_uc010_declaration_status.sql

Font: `sif/database/migrations/2026_10_08_000003_normalize_uc010_declaration_status.sql`; SHA256 `b5f49757b5a591b14f20ba5f6b0041a1b4332c60673921509d49e11ff2019b78`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- `sif_declaration`: ALTER_TABLE; columnes declarades STATUS; restriccions chk_sif_declaration_status_uc010; índexs cap.
- Triggers només referenciats: trg_sif_declaration_no_update, trg_sif_declaration_no_delete.

Fragment SQL exportat: `29_review_fragments/012_2026_10_08_000003_normalize_uc010_declaration_status.sql` (SOURCE ONLY).

### 2026_10_08_000004_harden_uc010_state_pointer.sql

Font: `sif/database/migrations/2026_10_08_000004_harden_uc010_state_pointer.sql`; SHA256 `62cf2f4cc7e61992bd425f175464f003be57c1f9b45f1c8b086005869cc996b0`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- Triggers només referenciats: trg_sif_version_state_validate_pointer.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_08_000005_harden_uc010_version_state_machine.sql

Font: `sif/database/migrations/2026_10_08_000005_harden_uc010_version_state_machine.sql`; SHA256 `89b5fda33a526485cb9768bbfd6c191c69c322af5f675b9922ad7b14a8ffe21d`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- Triggers només referenciats: trg_sif_version_validate_insert, trg_sif_version_validate_update, trg_sif_version_no_delete.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_08_000006_harden_uc010_authoritative_inserts.sql

Font: `sif/database/migrations/2026_10_08_000006_harden_uc010_authoritative_inserts.sql`; SHA256 `b93dd584d9f3a23c5cbbec4441985df929ac99da54b5565b16fb95b888c266c3`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- Triggers només referenciats: trg_sif_version_validate_insert, trg_sif_declaration_validate_insert, trg_sif_version_activation_validate_insert.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_08_000007_harden_uc010_authoritative_clock.sql

Font: `sif/database/migrations/2026_10_08_000007_harden_uc010_authoritative_clock.sql`; SHA256 `e3dde35be1e318440c0463c93d47c7a153948b334c6cd7b57ce7f876ac66d344`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- Triggers només referenciats: trg_sif_version_validate_insert, trg_sif_version_validate_update, trg_sif_declaration_validate_insert, trg_sif_version_activation_validate_insert.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_08_000009_harden_uc010_state_lock_version.sql

Font: `sif/database/migrations/2026_10_08_000009_harden_uc010_state_lock_version.sql`; SHA256 `c32b4d2b427da07c768e57ede2551200755f36b18cbaba1d82ccda4b69bebbb8`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- Triggers només referenciats: trg_sif_version_state_validate_pointer.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_08_000010_harden_uc010_activation_chain.sql

Font: `sif/database/migrations/2026_10_08_000010_harden_uc010_activation_chain.sql`; SHA256 `19b026e86a75e1208bc8f5993697957c3d2c01bba91a1f1922bf8d83455a8451`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- Triggers només referenciats: trg_sif_version_activation_validate_chain.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_08_000011_normalize_uc010_legacy_active_lock.sql

Font: `sif/database/migrations/2026_10_08_000011_normalize_uc010_legacy_active_lock.sql`; SHA256 `9a732bb659557761605235c5ab6f15fd050cfd409af960ad779b99bdb86d4110`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- Triggers només referenciats: trg_sif_version_state_validate_pointer.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_08_000012_harden_uc010_activation_trace_immutability.sql

Font: `sif/database/migrations/2026_10_08_000012_harden_uc010_activation_trace_immutability.sql`; SHA256 `e508180470093e8fb56552d0be292862dc7f36172972dae68be7f491542f9c0f`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP.

- Triggers només referenciats: trg_sif_audit_event_uc010_no_update, trg_sif_audit_event_uc010_no_delete, trg_operational_event_uc010_no_update, trg_operational_event_uc010_no_delete.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql

Font: `sif/database/migrations/2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql`; SHA256 `80fca2a81f50fa8b1c51eac856a00da324509046201e13396f45d565efcda648`.

Motiu: ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `novice_secretary_decision_journal`: ALTER_TABLE; columnes declarades STUDENT_RECIPIENT_HASH, SECRETARY_RECIPIENT_HASH; restriccions cap; índexs cap.

Fragment SQL exportat: `29_review_fragments/023_2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql` (SOURCE ONLY).

### 2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql

Font: `sif/database/migrations/2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql`; SHA256 `8a67c5d96128caeeb064ae46ccc9d4dfac3bcf32b947246ac75422f6d55bb601`.

Motiu: ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `novice_secretary_decision_journal`: ALTER_TABLE; columnes declarades cap; restriccions cap; índexs idx_uc111_journal_student_notice, idx_uc111_journal_secretary_notice.

Fragment SQL exportat: `29_review_fragments/024_2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql` (SOURCE ONLY).

### 2026_10_11_000001_add_sif_panel_dashboard.sql

Font: `sif/database/migrations/2026_10_11_000001_add_sif_panel_dashboard.sql`; SHA256 `fce9f310d1233f3931589b50bb0addf7fc6456bcc71b619d9c7786c20569c33a`.

Motiu: PREEXISTING_TABLES_REQUIRE_PHYSICAL_CONTRACT.

- `sif_panel_notification`: CREATE_TABLE; columnes declarades UUID_NOTIFICATION, EVENT_KEY, SOURCE_COMPONENT, CATEGORY, SEVERITY, STATUS, TITLE, SUMMARY, RESOURCE_TYPE, RESOURCE_ID, ROUTE_CODE, CORRELATION_ID, PUBLISHED_AT, RESOLVED_AT, EXPIRES_AT, CREATED_AT, UPDATED_AT; restriccions chk_sif_panel_notification_severity, chk_sif_panel_notification_status; índexs uq_sif_panel_notification_event, idx_sif_panel_notification_feed, idx_sif_panel_notification_resource, idx_sif_panel_notification_correlation.
- `sif_panel_notification_target`: CREATE_TABLE; columnes declarades ID, UUID_NOTIFICATION, CHANNEL, TARGET_TYPE, TARGET_KEY, CREATED_AT; restriccions fk_sif_panel_target_notification, chk_sif_panel_target_channel, chk_sif_panel_target_type, chk_sif_panel_target_all; índexs uq_sif_panel_target, idx_sif_panel_target_feed.
- `sif_panel_notification_user_state`: CREATE_TABLE; columnes declarades ID, UUID_NOTIFICATION, CHANNEL, ACTOR_SOURCE, ACTOR_ID, READ_AT, ACKNOWLEDGED_AT, DISMISSED_AT, UPDATED_AT; restriccions fk_sif_panel_user_state_notification, chk_sif_panel_user_state_channel; índexs uq_sif_panel_user_state, idx_sif_panel_user_unread.
- `sif_dashboard_user_preference`: CREATE_TABLE; columnes declarades ID, ACTOR_SOURCE, ACTOR_ID, DASHBOARD_CODE, SETTINGS_JSON, CREATED_AT, UPDATED_AT; restriccions cap; índexs uq_sif_dashboard_user.
- `sif_dashboard_alert_rule`: CREATE_TABLE; columnes declarades UUID_RULE, RULE_CODE, METRIC_CODE, COMPARISON_OPERATOR, THRESHOLD_VALUE, WINDOW_MINUTES, SEVERITY, ENABLED, COOLDOWN_MINUTES, CREATED_BY, UPDATED_BY, CREATED_AT, UPDATED_AT; restriccions chk_sif_dashboard_alert_operator, chk_sif_dashboard_alert_severity; índexs uq_sif_dashboard_alert_rule_code, idx_sif_dashboard_alert_metric.

Fragment SQL exportat: `29_review_fragments/025_2026_10_11_000001_add_sif_panel_dashboard.sql` (SOURCE ONLY).

### 2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql

Font: `sif/database/migrations/2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql`; SHA256 `68e87360efb93afb4cd0b0468095fe760f300753a95c370a20fc9abca61d1a9c`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP, ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `withdrawn_course_debt_authorization`: ALTER_TABLE; columnes declarades LINK_TOKEN_SHA256, LINK_EXPIRES_AT, UUID_INTENT, DS_ORDER, BILLING_SNAPSHOT_HASH, PAYER_SNAPSHOT_JSON; restriccions cap; índexs uq_withdrawn_link_token, uq_withdrawn_intent, uq_withdrawn_order.
- `withdrawn_course_debt_authorization`: ALTER_TABLE; columnes declarades cap; restriccions cap; índexs cap. ALTER amb DROP exclòs íntegrament del SQL exportat.
- `withdrawn_course_debt_authorization`: ALTER_TABLE; columnes declarades cap; restriccions chk_withdrawn_auth_state; índexs cap.
- `withdrawn_course_debt_authorization`: ALTER_TABLE; columnes declarades ACTIVE_ID_INSC; restriccions cap; índexs cap.

Fragment SQL exportat: `29_review_fragments/038_2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql` (SOURCE ONLY).

### 2026_10_12_000016_group_school_administrative_evidence.sql

Font: `sif/database/migrations/2026_10_12_000016_group_school_administrative_evidence.sql`; SHA256 `e4d6adc36463e959ff609aacd3e51fcb29aba8877d0c93be2feff49730efb25c`.

Motiu: ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `group_school_payer_assumption`: ALTER_TABLE; columnes declarades ADMINISTRATIVE_DECISION_JSON; restriccions cap; índexs cap.

Fragment SQL exportat: `29_review_fragments/041_2026_10_12_000016_group_school_administrative_evidence.sql` (SOURCE ONLY).

### 2026_10_16_000048_add_legacy_summary_revisions.sql

Font: `sif/database/migrations/2026_10_16_000048_add_legacy_summary_revisions.sql`; SHA256 `7993d4f7c8b444bd63549b0b5ef7a156a4faa033682677d32800e17a064a543d`.

Motiu: ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `sif_legacy_summary_revision`: CREATE_TABLE; columnes declarades UUID_FACTURA, VERSION_NO, SNAPSHOT_HASH, LAST_CHECKED_AT; restriccions fk_legacy_summary_revision_invoice; índexs idx_legacy_summary_refresh.
- `sif_legacy_summary_projection`: ALTER_TABLE; columnes declarades SUPERSEDED_BY; restriccions cap; índexs cap.

Fragment SQL exportat: `29_review_fragments/049_2026_10_16_000048_add_legacy_summary_revisions.sql` (SOURCE ONLY).

### 2026_10_26_000002_uc087_academic_participant_capacity.sql

Font: `sif/database/migrations/2026_10_26_000002_uc087_academic_participant_capacity.sql`; SHA256 `0bbef2863017391511dc7678de00438e29fddfc117ec487164c8b34ee1370899`.

Motiu: NONADDITIVE_OR_DYNAMIC_DDL_REQUIRES_REVIEW.

- SQL dinàmic: revisar la font canònica completa; no inferir-ne el resultat amb regex.
- `commercial_operation_party.NIF_CIF`: ampliar a VARCHAR mínim30, conservar amplades superiors, charset/collation, nul·labilitat, default i comentari. El SQL canònic exigeix metadades compatibles abans de PREPARE.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_27_000101_uc090_delivery_ack.sql

Font: `sif/database/migrations/2026_10_27_000101_uc090_delivery_ack.sql`; SHA256 `8a59aef0a94e09c2dd47b1148577108718498ab0d6505dbf98590149e25ff291`.

Motiu: ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `uc090_notification_outbox`: ALTER_TABLE; columnes declarades RECIPIENT_HASH, AUTHORIZATION_HASH, DELIVERY_LEASE_HASH, PROVIDER_ACK_HASH, SENT_AT; restriccions chk_uc090_delivery_verified_fields; índexs cap.

Fragment SQL exportat: `29_review_fragments/073_2026_10_27_000101_uc090_delivery_ack.sql` (SOURCE ONLY).

### 2026_10_27_000104_uc090_refund_review_grant.sql

Font: `sif/database/migrations/2026_10_27_000104_uc090_refund_review_grant.sql`; SHA256 `728f6427c02e909ea232ed52f7fc658f43b3fe3c1b9a8c430617f9abd143fe0f`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP, ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `uc090_postpayment_reviewer_grant`: ALTER_TABLE; columnes declarades cap; restriccions chk_uc090_review_action; índexs cap. ALTER amb DROP exclòs íntegrament del SQL exportat.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_28_000105_uc090_notification_recovery_grant.sql

Font: `sif/database/migrations/2026_10_28_000105_uc090_notification_recovery_grant.sql`; SHA256 `60cd8b7c41562a66c9e05ef4c962cbebd7c8fbf89aabb33ce7c8c10b6b0ec9ef`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP, ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `uc090_postpayment_reviewer_grant`: ALTER_TABLE; columnes declarades cap; restriccions chk_uc090_review_action; índexs cap. ALTER amb DROP exclòs íntegrament del SQL exportat.

Fragment SQL exportat: cap; el canvi no es pot separar del programa/DDL bloquejat.

### 2026_10_28_000107_uc090_family_fiscal_allocation.sql

Font: `sif/database/migrations/2026_10_28_000107_uc090_family_fiscal_allocation.sql`; SHA256 `03a448e704be0401eb2a4f0c143d18cf6925ff64f3aaf030754cc367689fded2`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP, ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `uc090_family_fiscal_allocation`: CREATE_TABLE; columnes declarades REQUEST_ID, APPROVAL_ID, ID_INSC, INTAKE_SOURCE_HASH, FAMILY_QUOTE_HASH, GRANT_HASH, PLAN_HASH, PLAN_JSON, APPROVED_BY, STATUS, RECORDED_AT; restriccions chk_uc090_family_allocation; índexs uq_uc090_family_allocation_grant.
- `uc090_postpayment_reviewer_grant`: ALTER_TABLE; columnes declarades cap; restriccions chk_uc090_review_action; índexs cap. ALTER amb DROP exclòs íntegrament del SQL exportat.

Fragment SQL exportat: `29_review_fragments/080_2026_10_28_000107_uc090_family_fiscal_allocation.sql` (SOURCE ONLY).

### 2026_10_28_000111_uc090_family_credit_settlement.sql

Font: `sif/database/migrations/2026_10_28_000111_uc090_family_credit_settlement.sql`; SHA256 `8635c5a7b0ad18db08a712ac215c88adfbf5f96c957841eda81f64cf94df5dd9`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP, ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `uc090_postpayment_reviewer_grant`: ALTER_TABLE; columnes declarades cap; restriccions chk_uc090_review_action; índexs cap. ALTER amb DROP exclòs íntegrament del SQL exportat.
- `uc090_family_settlement_outcome`: CREATE_TABLE; columnes declarades CASE_ID, SETTLEMENT_REQUEST_ID, CHOICE_OPTION, PLAN_HASH, EFFECT_UUID, CERTIFICATE_JSON, CERTIFICATE_HASH, STATUS, RECORDED_AT; restriccions fk_uc090_family_effect_case, chk_uc090_family_effect_type, chk_uc090_family_effect_status, chk_uc090_family_effect_json; índexs uq_uc090_family_effect_request, uq_uc090_family_effect_uuid.
- `uc090_family_notification_outbox`: CREATE_TABLE; columnes declarades EVENT_KEY, CASE_ID, EVENT_TYPE, EVIDENCE_HASH, STATUS, ATTEMPTS, LEASE_TOKEN, PROVIDER_ACK_HASH, LAST_ERROR_CODE, CREATED_AT, SENT_AT; restriccions fk_uc090_family_outbox_case, chk_uc090_family_notification_type, chk_uc090_family_notification_status, chk_uc090_family_notification_attempts; índexs uq_uc090_family_notification_case.

Fragment SQL exportat: `29_review_fragments/084_2026_10_28_000111_uc090_family_credit_settlement.sql` (SOURCE ONLY).

### 2026_10_28_000112_uc090_family_refund_attestation.sql

Font: `sif/database/migrations/2026_10_28_000112_uc090_family_refund_attestation.sql`; SHA256 `ee865d2b80883137a27e40de109d75b64531484ea115ff71b0d76f1acc40da3e`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP, ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `uc090_postpayment_reviewer_grant`: ALTER_TABLE; columnes declarades cap; restriccions chk_uc090_review_action; índexs cap. ALTER amb DROP exclòs íntegrament del SQL exportat.
- `uc090_family_refund_attestation`: CREATE_TABLE; columnes declarades EVIDENCE_ID, CASE_ID, SETTLEMENT_REQUEST_ID, EXTERNAL_REFERENCE, ENVIRONMENT, KEY_ID, STATUS, EVIDENCE_JSON, EVIDENCE_HASH, EXTERNAL_SIGNATURE, IMPORTED_BY, RECORDED_AT; restriccions fk_uc090_family_attested_case, chk_uc090_family_refund_status, chk_uc090_family_refund_env, chk_uc090_family_refund_json; índexs uq_uc090_family_refund_case, uq_uc090_family_refund_request, uq_uc090_family_refund_external.

Fragment SQL exportat: `29_review_fragments/085_2026_10_28_000112_uc090_family_refund_attestation.sql` (SOURCE ONLY).

### 2026_10_28_000113_uc090_family_notification_contact.sql

Font: `sif/database/migrations/2026_10_28_000113_uc090_family_notification_contact.sql`; SHA256 `827c96d10c3ddca98346ed0ee3525eeb7879a1470b74301b1630d6618c4e71ff`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP, ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `uc090_postpayment_reviewer_grant`: ALTER_TABLE; columnes declarades cap; restriccions chk_uc090_review_action; índexs cap. ALTER amb DROP exclòs íntegrament del SQL exportat.
- `uc090_family_notification_contact`: CREATE_TABLE; columnes declarades CASE_ID, IDENTITY_BINDING_ID, IDENTITY_HASH, PAYER_PARTY_KEY, VERIFIED_EMAIL, RECIPIENT_HASH, EVIDENCE_REF, EVIDENCE_HASH, EVIDENCE_SIZE, REVIEW_STATEMENT, REVIEWED_BY, STATUS, AUTHORIZED_AT; restriccions fk_uc090_family_contact_case, fk_uc090_family_contact_identity, chk_uc090_family_contact_proof, chk_uc090_family_contact_status; índexs cap.
- `uc090_family_notification_outbox`: ALTER_TABLE; columnes declarades RECIPIENT_HASH, AUTHORIZATION_HASH, CLAIMED_AT; restriccions cap; índexs cap.

Fragment SQL exportat: `29_review_fragments/086_2026_10_28_000113_uc090_family_notification_contact.sql` (SOURCE ONLY).

### 2026_10_28_000114_uc090_family_notification_reconciliation.sql

Font: `sif/database/migrations/2026_10_28_000114_uc090_family_notification_reconciliation.sql`; SHA256 `6f4a53debc3b918d5ceffa26b1fb36b376efd0c69a41051e407b39ab52785943`.

Motiu: CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP, ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW.

- `uc090_postpayment_reviewer_grant`: ALTER_TABLE; columnes declarades cap; restriccions chk_uc090_review_action; índexs cap. ALTER amb DROP exclòs íntegrament del SQL exportat.
- `uc090_family_notification_reconciliation`: CREATE_TABLE; columnes declarades EVENT_KEY, CASE_ID, REQUEST_ID, FINGERPRINT, PROVIDER_REF_HASH, PROVIDER_ACK_HASH, EVIDENCE_REF, EVIDENCE_HASH, EVIDENCE_SIZE, REVIEWED_BY, RECORDED_AT; restriccions fk_uc090_family_smtp_outbox, chk_uc090_family_smtp_evidence; índexs uq_uc090_family_smtp_recovery_request.

Fragment SQL exportat: `29_review_fragments/087_2026_10_28_000114_uc090_family_notification_reconciliation.sql` (SOURCE ONLY).
