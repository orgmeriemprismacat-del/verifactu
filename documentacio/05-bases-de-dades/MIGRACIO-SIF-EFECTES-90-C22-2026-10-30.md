# Matriu executiva SIF: fonts pendents i revisió per fitxer

Continuació22: 59 rutes addicionals acreditades amb decisions, contractes i consumidors; UNKNOWN 65 → 6. Notes i matriu21 preservades. Rutar revisió no aprova efectes, permisos, fiscalitat, DDL o activació. Les referències de PR són evidència datada del dossier; aquest procés no consulta GitHub. Tots 65 UNKNOWN inicials estan revisats:59 tenen ruta acreditada i6 conserven UNKNOWN amb evidència i responsabilitat tècnica separada; cap queda pendent de primera lectura.

Inventari offline de 90 fitxers:88 originals, ampliació de capacitat89 i reconciliació additiva de CHECK90. Sense connexió, execució, seeds o ledger. Reutilitza el manifest estructural original i el seu inspector; conserva els artefactes88/89 i no exporta SQL alternatiu dels dos fitxers nous.

Snapshot inicial: 95 taules i 58 migracions al ledger. Fitxers amb DROP: 21; DML persistent: 4; triggers: 12; DDL dinàmic: 4. Routing de revisió encara no acreditat per a 6 fitxers.

**Aplicació real autoritzada per aquest inventari: cap.** El mateix MigrationRunner implementa la qualificació tècnica1–90; per sobre14 només laboratoris aïllats, amb fonts i ledger canònics. EXEC17 limita les substitucions de cinc triggers; EXEC20 limita set substitucions de dos CHECK. Els efectes literals dels88 SQL originals continuen inventariats sense reclassificar-los. El25 pot conservar el dashboard legacy sense CHECK; el88 exigeix el resultat exacte dels vuit CHECK. El89 amplia ACTION_CODE de30 a64 sense concedir permisos o executar serveis UC090. El90 afegeix només els CHECK finals absents dels58 fitxers registrats, segons EXEC21; un ledger històric no acredita equivalència física. Les dades incompatibles queden en revisió. Aquest compositor no executa les proves natives ni acredita el destí actual.

Els88 originals mantenen21 fitxers amb DROP,4 amb DML,12 amb triggers i3 amb DDL dinàmic. El90 afegeix un quart fitxer dinàmic al conjunt actual, sense nous DROP, DML o triggers.

Presència inicial no acredita equivalència física, dependències completes o represa. El propietari funcional UNKNOWN requereix acreditació; el routing documentat tampoc autoritza aplicar.

| Pas | Font canònica completa | Efectes inventariats | Routing acreditat | DDL prèviament declarat |
| --- | --- | --- | --- | --- |
| 1 | [2026_10_02_000033_allow_usoc_course_change_execution.sql](../../sif/database/migrations/2026_10_02_000033_allow_usoc_course_change_execution.sql) | usoc_lifecycle_execution; DROP:1 | UC013_USOC_LIFECYCLE_AND_FUND_SCOPE | usoc_lifecycle_execution: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 2 | [2026_10_04_000001_harden_uc010_version_governance.sql](../../sif/database/migrations/2026_10_04_000001_harden_uc010_version_governance.sql) | sif_version, sif_version_activation; DROP:2; triggers:2 | UC010_VERSION_GOVERNANCE_INITIAL_HARDENING | sif_version: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_version_activation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 3 | [2026_10_04_000002_harden_uc010_singleton_state.sql](../../sif/database/migrations/2026_10_04_000002_harden_uc010_singleton_state.sql) | sif_version_state; DROP:1; DML:sif_version_state; triggers:1 | UC010_VERSION_GOVERNANCE_INITIAL_HARDENING | sif_version_state: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 4 | [2026_10_04_000033_serialize_usoc_validation_by_inscription.sql](../../sif/database/migrations/2026_10_04_000033_serialize_usoc_validation_by_inscription.sql) | usoc_validation_decision | UC019_USOC_VALIDATION_SERIALIZATION | usoc_validation_decision: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 5 | [2026_10_08_000001_add_aeat_attempt_release_id.sql](../../sif/database/migrations/2026_10_08_000001_add_aeat_attempt_release_id.sql) | aeat_submission_attempt | UC009_AEAT_ATTEMPT_RELEASE | aeat_submission_attempt: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 6 | [2026_10_08_000001_add_debt_claim_case.sql](../../sif/database/migrations/2026_10_08_000001_add_debt_claim_case.sql) | debt_claim_case, debt_claim_event | UNKNOWN AUDITAT; revisió tècnica: UC012 source224 and existing claim repository | factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; debt_claim_case: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW |
| 7 | [2026_10_08_000001_guard_active_usoc_course_change.sql](../../sif/database/migrations/2026_10_08_000001_guard_active_usoc_course_change.sql) | usoc_lifecycle_execution | UC013_USOC_LIFECYCLE_AND_FUND_SCOPE | usoc_lifecycle_execution: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 8 | [2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql](../../sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql) | historical_invoice_legacy_coverage; DML:historical_invoice_legacy_coverage | UC011_PR870 | factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 9 | [2026_10_08_000001_harden_uc010_declaration_immutability.sql](../../sif/database/migrations/2026_10_08_000001_harden_uc010_declaration_immutability.sql) | DROP:2; triggers:2 | UC010_GUARD_DOMAIN | Revisar font completa |
| 10 | [2026_10_08_000002_add_notification_cancellation.sql](../../sif/database/migrations/2026_10_08_000002_add_notification_cancellation.sql) | notification_outbox | UNKNOWN AUDITAT; revisió tècnica: UC012 source224 and shared notification outbox | notification_outbox: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 11 | [2026_10_08_000002_harden_uc010_single_activation.sql](../../sif/database/migrations/2026_10_08_000002_harden_uc010_single_activation.sql) | sif_version_activation | UC010_GUARD_DOMAIN | sif_version_activation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 12 | [2026_10_08_000003_normalize_uc010_declaration_status.sql](../../sif/database/migrations/2026_10_08_000003_normalize_uc010_declaration_status.sql) | sif_declaration; DROP:2; DML:sif_declaration; triggers:2 | UC010_GUARD_DOMAIN | sif_declaration: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 13 | [2026_10_08_000004_harden_uc010_state_pointer.sql](../../sif/database/migrations/2026_10_08_000004_harden_uc010_state_pointer.sql) | DROP:1; triggers:1 | UC010_GUARD_DOMAIN | Revisar font completa |
| 14 | [2026_10_08_000005_harden_uc010_version_state_machine.sql](../../sif/database/migrations/2026_10_08_000005_harden_uc010_version_state_machine.sql) | DROP:3; triggers:3 | UC010_GUARD_DOMAIN | Revisar font completa |
| 15 | [2026_10_08_000006_harden_uc010_authoritative_inserts.sql](../../sif/database/migrations/2026_10_08_000006_harden_uc010_authoritative_inserts.sql) | DROP:3; triggers:3 | UC010_GUARD_DOMAIN | Revisar font completa |
| 16 | [2026_10_08_000007_harden_uc010_authoritative_clock.sql](../../sif/database/migrations/2026_10_08_000007_harden_uc010_authoritative_clock.sql) | DROP:4; triggers:4 | UC010_GUARD_DOMAIN | Revisar font completa |
| 17 | [2026_10_08_000008_add_seed_migration_ledger.sql](../../sif/database/migrations/2026_10_08_000008_add_seed_migration_ledger.sql) | sif_seed_migration | UC010_GUARD_DOMAIN | Revisar font completa |
| 18 | [2026_10_08_000009_harden_uc010_state_lock_version.sql](../../sif/database/migrations/2026_10_08_000009_harden_uc010_state_lock_version.sql) | DROP:1; triggers:1 | UC010_GUARD_DOMAIN | Revisar font completa |
| 19 | [2026_10_08_000010_harden_uc010_activation_chain.sql](../../sif/database/migrations/2026_10_08_000010_harden_uc010_activation_chain.sql) | DROP:1; triggers:1 | UC010_GUARD_DOMAIN | Revisar font completa |
| 20 | [2026_10_08_000011_normalize_uc010_legacy_active_lock.sql](../../sif/database/migrations/2026_10_08_000011_normalize_uc010_legacy_active_lock.sql) | DROP:1; DML:sif_version_state; triggers:1 | UC010_GUARD_DOMAIN | Revisar font completa |
| 21 | [2026_10_08_000012_harden_uc010_activation_trace_immutability.sql](../../sif/database/migrations/2026_10_08_000012_harden_uc010_activation_trace_immutability.sql) | DROP:4; triggers:4 | UC010_GUARD_DOMAIN | Revisar font completa |
| 22 | [2026_10_09_000038_add_novice_secretary_decision_journal.sql](../../sif/database/migrations/2026_10_09_000038_add_novice_secretary_decision_journal.sql) | novice_secretary_decision_journal | UC111_DURABLE_SECRETARY_JOURNAL | commercial_operation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 23 | [2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql](../../sif/database/migrations/2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql) | novice_secretary_decision_journal | UC111_DURABLE_SECRETARY_JOURNAL | novice_secretary_decision_journal: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 24 | [2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql](../../sif/database/migrations/2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql) | novice_secretary_decision_journal | UC111_DURABLE_SECRETARY_JOURNAL | novice_secretary_decision_journal: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 25 | [2026_10_11_000001_add_sif_panel_dashboard.sql](../../sif/database/migrations/2026_10_11_000001_add_sif_panel_dashboard.sql) | sif_dashboard_alert_rule, sif_dashboard_user_preference, sif_panel_notification, sif_panel_notification_target, sif_panel_notification_user_state | UNKNOWN AUDITAT; revisió tècnica: PR1410 canonical dashboard structure and existing dashboard consumer | sif_panel_notification: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_panel_notification: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 26 | [2026_10_11_000001_index_uc074_approval_lookup.sql](../../sif/database/migrations/2026_10_11_000001_index_uc074_approval_lookup.sql) | sif_audit_event | UC074_APPROVAL_LOOKUP | sif_audit_event: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 27 | [2026_10_11_000002_add_commercial_course_invoice_coverage.sql](../../sif/database/migrations/2026_10_11_000002_add_commercial_course_invoice_coverage.sql) | commercial_course_invoice_coverage | UC014_UC023_COURSE_RECEIPT_COVERAGE | factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; commercial_operation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 28 | [2026_10_11_000002_add_redsys_course_balance_lock.sql](../../sif/database/migrations/2026_10_11_000002_add_redsys_course_balance_lock.sql) | redsys_course_balance_lock | UC014_UC023_COURSE_RECEIPT_COVERAGE | Revisar font completa |
| 29 | [2026_10_11_000002_course_redsys_fiscal_links.sql](../../sif/database/migrations/2026_10_11_000002_course_redsys_fiscal_links.sql) | course_payment_fiscal_link | UC014_UC023_COURSE_RECEIPT_COVERAGE | factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; payment_transaction: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 30 | [2026_10_11_000003_course_receipt_invoice_allocations.sql](../../sif/database/migrations/2026_10_11_000003_course_receipt_invoice_allocations.sql) | course_payment_fiscal_allocation | UC014_UC023_COURSE_RECEIPT_COVERAGE | course_payment_fiscal_link: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 31 | [2026_10_12_000005_shared_receipt_fund_ownership.sql](../../sif/database/migrations/2026_10_12_000005_shared_receipt_fund_ownership.sql) | shared_receipt_fund_ownership | UC015_UC016_IMMUTABLE_SHARED_FUND_OWNERSHIP | enrollment_fund_movement: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; payment_transaction: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 32 | [2026_10_12_000006_create_enrollment_payment_flow_lock.sql](../../sif/database/migrations/2026_10_12_000006_create_enrollment_payment_flow_lock.sql) | enrollment_payment_flow_lock | UNKNOWN AUDITAT; revisió tècnica: Shared UC014/UC006 payment-flow concurrency consumers | Revisar font completa |
| 33 | [2026_10_12_000007_shared_verified_receipt_owner.sql](../../sif/database/migrations/2026_10_12_000007_shared_verified_receipt_owner.sql) | shared_receipt_verified_owner | SHARED_VERIFIED_OWNER_LEGACY_AND_UC090_SURPLUS | redsys_payment_intent: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; commercial_operation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 34 | [2026_10_12_000008_manual_shared_receipt_payer_source.sql](../../sif/database/migrations/2026_10_12_000008_manual_shared_receipt_payer_source.sql) | manual_shared_receipt_payer_source | UC006_ORDERED_SHARED_MANUAL_PAYER_SOURCE | Revisar font completa |
| 35 | [2026_10_12_000010_add_redsys_intent_revocation.sql](../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql) | redsys_payment_intent_revocation | UC006_PAYMENT_AUTHORIZATION_REVOCATION | redsys_payment_intent: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 36 | [2026_10_12_000011_add_payment_link_source_block.sql](../../sif/database/migrations/2026_10_12_000011_add_payment_link_source_block.sql) | payment_link_source_block | UC006_PAYMENT_AUTHORIZATION_REVOCATION | Revisar font completa |
| 37 | [2026_10_12_000012_add_withdrawn_course_debt_authorization.sql](../../sif/database/migrations/2026_10_12_000012_add_withdrawn_course_debt_authorization.sql) | withdrawn_course_debt_authorization | UC006_ORIGINAL_WITHDRAWN_COURSE_DEBT_LINK | factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 38 | [2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql](../../sif/database/migrations/2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql) | withdrawn_course_debt_authorization; DROP:1 | UC006_ORIGINAL_WITHDRAWN_COURSE_DEBT_LINK | withdrawn_course_debt_authorization: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; withdrawn_course_debt_authorization: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; withdrawn_course_debt_authorization: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; withdrawn_course_debt_authorization: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 39 | [2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql](../../sif/database/migrations/2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql) | withdrawn_course_debt_link_cancellation | UC006_ORIGINAL_WITHDRAWN_COURSE_DEBT_LINK | withdrawn_course_debt_authorization: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 40 | [2026_10_12_000015_group_school_payer_assumption.sql](../../sif/database/migrations/2026_10_12_000015_group_school_payer_assumption.sql) | group_school_payer_assumption | UC063_SCHOOL_TAKEOVER_UC006_POLICY_BOUNDARY | commercial_operation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 41 | [2026_10_12_000016_group_school_administrative_evidence.sql](../../sif/database/migrations/2026_10_12_000016_group_school_administrative_evidence.sql) | group_school_payer_assumption | UC063_SCHOOL_TAKEOVER_UC006_POLICY_BOUNDARY | group_school_payer_assumption: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 42 | [2026_10_14_000000_prepare_web_invoice_relation_outbox.sql](../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql) | web_invoice_relation_outbox, web_invoice_relation_projection_event | UC013_STATIC_OUTBOX_PRELUDE_ORIGIN | factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 43 | [2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql](../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql) | DDL dinàmic | UNKNOWN AUDITAT; revisió tècnica: PR1410 dynamic UUID compatibility companion guard | Revisar font completa |
| 44 | [2026_10_14_000001_add_redsys_signed_callback_evidence.sql](../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql) | redsys_signed_callback_evidence | UC052_SIGNED_CALLBACK_CUSTODY | Revisar font completa |
| 45 | [2026_10_14_000001_add_web_invoice_relation_outbox.sql](../../sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql) | web_invoice_relation_outbox, web_invoice_relation_projection_event | UC014_SHARED_WEB_RELATION_OUTBOX_838 | factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 46 | [2026_10_16_000001_add_verified_course_intent_retirement.sql](../../sif/database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql) | redsys_verified_intent_retirement | UC112_VERIFIED_COURSE_INTENT_RETIREMENT | Revisar font completa |
| 47 | [2026_10_16_000044_add_fact_relation_maintenance_commands.sql](../../sif/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_commands.sql) | fact_relation_maintenance_command | UC044_WEB_DOCUMENT_RELATION_MAINTENANCE | Revisar font completa |
| 48 | [2026_10_16_000047_add_legacy_summary_projection_journal.sql](../../sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql) | sif_legacy_summary_projection, sif_legacy_summary_projection_event, sif_legacy_summary_projection_item | UC047_POSTCOMMIT_SUMMARY_JOURNAL_AND_REVISIONS | factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; payment_transaction: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_legacy_summary_projection: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW; sif_legacy_summary_projection: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW |
| 49 | [2026_10_16_000048_add_legacy_summary_revisions.sql](../../sif/database/migrations/2026_10_16_000048_add_legacy_summary_revisions.sql) | sif_legacy_summary_projection, sif_legacy_summary_revision | UC047_POSTCOMMIT_SUMMARY_JOURNAL_AND_REVISIONS | factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_legacy_summary_projection: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 50 | [2026_10_16_000116_add_discount_evidence_review_work.sql](../../sif/database/migrations/2026_10_16_000116_add_discount_evidence_review_work.sql) | discount_evidence_access_grant, discount_evidence_hold, discount_evidence_work | UC116_SENSITIVE_DISCOUNT_REVIEW | discount_validation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; discount_evidence: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; discount_validation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; discount_evidence: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 51 | [2026_10_17_000020_uc020b_operation_request_grant.sql](../../sif/database/migrations/2026_10_17_000020_uc020b_operation_request_grant.sql) | uc020b_operation_request_grant | UC020B_OPERATION_INTAKE_GRANT | commercial_operation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 52 | [2026_10_23_000001_uc023_independent_attested_receipt.sql](../../sif/database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql) | manual_first_fraction_attested_receipt | UC023_DISTINCT_INDEPENDENT_HUMAN_AND_FISCAL_EVIDENCE | Revisar font completa |
| 53 | [2026_10_23_000002_uc023_human_bank_review.sql](../../sif/database/migrations/2026_10_23_000002_uc023_human_bank_review.sql) | manual_bank_human_review | UC023_DISTINCT_INDEPENDENT_HUMAN_AND_FISCAL_EVIDENCE | Revisar font completa |
| 54 | [2026_10_24_000001_uc023_fiscal_approval.sql](../../sif/database/migrations/2026_10_24_000001_uc023_fiscal_approval.sql) | uc023_fiscal_approval | UC023_DISTINCT_INDEPENDENT_HUMAN_AND_FISCAL_EVIDENCE | Revisar font completa |
| 55 | [2026_10_24_000090_uc090_late_discount_customer_choice.sql](../../sif/database/migrations/2026_10_24_000090_uc090_late_discount_customer_choice.sql) | uc090_late_discount_choice | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | Revisar font completa |
| 56 | [2026_10_26_000001_add_atomic_incident_commands.sql](../../sif/database/migrations/2026_10_26_000001_add_atomic_incident_commands.sql) | sif_incident_atomic_command, sif_incident_command_actor, sif_incident_command_binding | UC008_LOCAL_ATOMIC_INCIDENT_RECOVERY | sif_incident_command_actor: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW; sif_incident_atomic_command: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW; sif_incident_action: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; errors_verifactu: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 57 | [2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql](../../sif/database/migrations/2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql) | enrollment_fund_movement | UC013_USOC_LIFECYCLE_AND_FUND_SCOPE | enrollment_fund_movement: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 58 | [2026_10_26_000002_uc087_academic_participant_capacity.sql](../../sif/database/migrations/2026_10_26_000002_uc087_academic_participant_capacity.sql) | DDL dinàmic | UC087_ACADEMIC_PARTICIPANT_CAPACITY | Revisar font completa |
| 59 | [2026_10_26_000090_uc090_postpay_commercial_approval.sql](../../sif/database/migrations/2026_10_26_000090_uc090_postpay_commercial_approval.sql) | uc090_postpayment_commercial_approval | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | payment_transaction: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 60 | [2026_10_26_000091_uc090_postpay_coverage.sql](../../sif/database/migrations/2026_10_26_000091_uc090_postpay_coverage.sql) | uc090_postpayment_coverage | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_postpayment_commercial_approval: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 61 | [2026_10_26_000092_uc090_canonical_outcome.sql](../../sif/database/migrations/2026_10_26_000092_uc090_canonical_outcome.sql) | uc090_canonical_outcome | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_late_discount_choice: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 62 | [2026_10_27_000001_add_legacy_reconciliation_commands.sql](../../sif/database/migrations/2026_10_27_000001_add_legacy_reconciliation_commands.sql) | legacy_reconciliation_command | UC082_CANONICAL_RECONCILIATION_COMMANDS | reconciliation_item: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 63 | [2026_10_27_000001_add_recipient_scoped_checkout.sql](../../sif/database/migrations/2026_10_27_000001_add_recipient_scoped_checkout.sql) | commercial_operation_line_recipient, shared_recipient_payment_request | UC088_RECIPIENT_SCOPED_CHECKOUT | commercial_operation_line: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; commercial_operation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; commercial_operation_party: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; commercial_operation: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; redsys_payment_intent: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; payment_transaction: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 64 | [2026_10_27_000080_external_fiscal_document_grants.sql](../../sif/database/migrations/2026_10_27_000080_external_fiscal_document_grants.sql) | fiscal_document_access_grant, fiscal_document_identity_binding | UC080_EXTERNAL_DOCUMENT_ACCESS_WITH_UC102_UC126_IDENTITY_DEPENDENCIES | fiscal_document_identity_binding: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW; factura_documents: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; factura: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 65 | [2026_10_27_000093_uc090_postpayment_request.sql](../../sif/database/migrations/2026_10_27_000093_uc090_postpayment_request.sql) | uc090_postpayment_request | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | payment_transaction: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 66 | [2026_10_27_000094_uc090_grant_intake_link.sql](../../sif/database/migrations/2026_10_27_000094_uc090_grant_intake_link.sql) | uc090_grant_intake_link | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_postpayment_commercial_approval: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_postpayment_request: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 67 | [2026_10_27_000095_uc090_commercial_authorities.sql](../../sif/database/migrations/2026_10_27_000095_uc090_commercial_authorities.sql) | uc090_postpayment_reviewer_grant, uc090_postpayment_rule_registry | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_postpayment_request: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 68 | [2026_10_27_000096_uc090_approved_price.sql](../../sif/database/migrations/2026_10_27_000096_uc090_approved_price.sql) | uc090_postpayment_approved_price | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_postpayment_request: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_postpayment_rule_registry: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 69 | [2026_10_27_000097_uc090_private_review.sql](../../sif/database/migrations/2026_10_27_000097_uc090_private_review.sql) | uc090_postpayment_reviewed_proof | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_postpayment_approved_price: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_postpayment_rule_registry: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 70 | [2026_10_27_000098_uc090_price_authority.sql](../../sif/database/migrations/2026_10_27_000098_uc090_price_authority.sql) | uc090_postpayment_price_authority | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_postpayment_request: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_postpayment_rule_registry: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 71 | [2026_10_27_000099_uc090_postpayment_private_proof.sql](../../sif/database/migrations/2026_10_27_000099_uc090_postpayment_private_proof.sql) | uc090_postpayment_proof_attachment, uc090_postpayment_proof_decision, uc090_postpayment_proof_upload | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_postpayment_request: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_postpayment_proof_upload: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW; uc090_postpayment_proof_attachment: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW; uc090_postpayment_rule_registry: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 72 | [2026_10_27_000100_uc090_notification_outbox.sql](../../sif/database/migrations/2026_10_27_000100_uc090_notification_outbox.sql) | uc090_notification_outbox | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_late_discount_choice: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 73 | [2026_10_27_000101_uc090_delivery_ack.sql](../../sif/database/migrations/2026_10_27_000101_uc090_delivery_ack.sql) | uc090_notification_outbox | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_notification_outbox: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 74 | [2026_10_27_000102_uc090_payer_consent.sql](../../sif/database/migrations/2026_10_27_000102_uc090_payer_consent.sql) | uc090_payer_consent, uc090_payer_context, uc090_payer_mandate | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_late_discount_choice: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_late_discount_choice: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; fiscal_document_identity_binding: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_late_discount_choice: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_payer_mandate: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW |
| 75 | [2026_10_27_000103_uc090_independent_refund.sql](../../sif/database/migrations/2026_10_27_000103_uc090_independent_refund.sql) | uc090_refund_attested_confirmation | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_late_discount_choice: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 76 | [2026_10_27_000104_uc090_refund_review_grant.sql](../../sif/database/migrations/2026_10_27_000104_uc090_refund_review_grant.sql) | uc090_postpayment_reviewer_grant; DROP:1 | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_postpayment_reviewer_grant: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 77 | [2026_10_28_000035_add_fiscal_audit_grants.sql](../../sif/database/migrations/2026_10_28_000035_add_fiscal_audit_grants.sql) | fiscal_audit_grant, fiscal_audit_grant_invoice | UC035_FISCAL_AUDIT_GRANT_LIFECYCLE | fiscal_audit_grant: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW |
| 78 | [2026_10_28_000105_uc090_notification_recovery_grant.sql](../../sif/database/migrations/2026_10_28_000105_uc090_notification_recovery_grant.sql) | uc090_postpayment_reviewer_grant; DROP:1 | UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295 | uc090_postpayment_reviewer_grant: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 79 | [2026_10_28_000106_uc090_family_contract_scope.sql](../../sif/database/migrations/2026_10_28_000106_uc090_family_contract_scope.sql) | uc090_family_contract_scope | UC090_ENVIRONMENT_VALIDATION_1403 | Revisar font completa |
| 80 | [2026_10_28_000107_uc090_family_fiscal_allocation.sql](../../sif/database/migrations/2026_10_28_000107_uc090_family_fiscal_allocation.sql) | uc090_family_fiscal_allocation, uc090_postpayment_reviewer_grant; DROP:1 | UC090_ENVIRONMENT_VALIDATION_1403 | uc090_postpayment_reviewer_grant: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 81 | [2026_10_28_000108_uc090_family_payer_allocation.sql](../../sif/database/migrations/2026_10_28_000108_uc090_family_payer_allocation.sql) | uc090_family_payer_allocation | UC090_ENVIRONMENT_VALIDATION_1403 | Revisar font completa |
| 82 | [2026_10_28_000109_uc090_family_payer_lot_reservation.sql](../../sif/database/migrations/2026_10_28_000109_uc090_family_payer_lot_reservation.sql) | uc090_family_payer_lot_reservation | UC090_ENVIRONMENT_VALIDATION_1403 | uc090_family_payer_allocation: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 83 | [2026_10_28_000110_uc090_family_payer_consent.sql](../../sif/database/migrations/2026_10_28_000110_uc090_family_payer_consent.sql) | uc090_family_payer_case, uc090_family_payer_consent | UC090_ENVIRONMENT_VALIDATION_1403 | uc090_family_payer_allocation: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; fiscal_document_identity_binding: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_family_payer_case: DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW |
| 84 | [2026_10_28_000111_uc090_family_credit_settlement.sql](../../sif/database/migrations/2026_10_28_000111_uc090_family_credit_settlement.sql) | uc090_family_notification_outbox, uc090_family_settlement_outcome, uc090_postpayment_reviewer_grant; DROP:1 | UC090_ENVIRONMENT_VALIDATION_1403 | uc090_postpayment_reviewer_grant: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_family_payer_case: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_family_payer_case: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 85 | [2026_10_28_000112_uc090_family_refund_attestation.sql](../../sif/database/migrations/2026_10_28_000112_uc090_family_refund_attestation.sql) | uc090_family_refund_attestation, uc090_postpayment_reviewer_grant; DROP:1 | UC090_ENVIRONMENT_VALIDATION_1403 | uc090_postpayment_reviewer_grant: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_family_payer_case: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 86 | [2026_10_28_000113_uc090_family_notification_contact.sql](../../sif/database/migrations/2026_10_28_000113_uc090_family_notification_contact.sql) | uc090_family_notification_contact, uc090_family_notification_outbox, uc090_postpayment_reviewer_grant; DROP:1 | UC090_ENVIRONMENT_VALIDATION_1403 | uc090_postpayment_reviewer_grant: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_family_payer_case: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; fiscal_document_identity_binding: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_family_notification_outbox: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 87 | [2026_10_28_000114_uc090_family_notification_reconciliation.sql](../../sif/database/migrations/2026_10_28_000114_uc090_family_notification_reconciliation.sql) | uc090_family_notification_reconciliation, uc090_postpayment_reviewer_grant; DROP:1 | UC090_ENVIRONMENT_VALIDATION_1403 | uc090_postpayment_reviewer_grant: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION; uc090_family_notification_outbox: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 88 | [2026_10_29_000001_reconcile_existing_dashboard_checks.sql](../../sif/database/migrations/2026_10_29_000001_reconcile_existing_dashboard_checks.sql) | sif_dashboard_alert_rule, sif_panel_notification, sif_panel_notification_target, sif_panel_notification_user_state; DDL dinàmic | UNKNOWN AUDITAT; revisió tècnica: PR1410 exact dashboard final-CHECK reconciliation | sif_panel_notification: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_panel_notification: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_panel_notification_target: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_panel_notification_target: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_panel_notification_target: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_panel_notification_user_state: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_dashboard_alert_rule: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; sif_dashboard_alert_rule: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |
| 89 | [2026_10_30_000001_widen_uc090_reviewer_action_code.sql](../../sif/database/migrations/2026_10_30_000001_widen_uc090_reviewer_action_code.sql) | uc090_postpayment_reviewer_grant | UC090_EXISTING_CONSUMER_CAPACITY_REPAIR | uc090_postpayment_reviewer_grant: DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION |
| 90 | [2026_10_30_000002_reconcile_registered_baseline_checks.sql](../../sif/database/migrations/2026_10_30_000002_reconcile_registered_baseline_checks.sql) | course_change_economic_movement, course_change_event, course_change_phase_event, credit_balance, discount_evidence, enrollment_cancellation_case, enrollment_fund_movement, enrollment_fund_movement_provenance, novice_promotion_application, novice_promotion_application_transfer, novice_promotion_code_outbox, novice_promotion_derived_application, novice_promotion_derived_balance, novice_promotion_email_challenge, novice_promotion_grant, novice_promotion_root_refund_recovery, novice_promotion_root_refund_review, usoc_lifecycle_execution, usoc_validation_decision; DDL dinàmic | REGISTERED_BASELINE_CHECK_RECONCILIATION_1410 | course_change_economic_movement: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; course_change_economic_movement: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; course_change_event: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; course_change_phase_event: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; credit_balance: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; discount_evidence: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; discount_evidence: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; enrollment_cancellation_case: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; enrollment_fund_movement: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; enrollment_fund_movement: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; enrollment_fund_movement: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; enrollment_fund_movement: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; enrollment_fund_movement_provenance: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; enrollment_fund_movement_provenance: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; enrollment_fund_movement_provenance: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; enrollment_fund_movement_provenance: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_application: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_application: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_application: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_application_transfer: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_application_transfer: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_application_transfer: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_application_transfer: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_application_transfer: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_application_transfer: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_code_outbox: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_code_outbox: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_application: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_application: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_application: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_application: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_application: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_application: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_application: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_balance: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_balance: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_balance: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_derived_balance: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_email_challenge: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_grant: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_grant: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_root_refund_recovery: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_root_refund_recovery: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_root_refund_recovery: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_root_refund_recovery: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_root_refund_recovery: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_root_refund_review: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_root_refund_review: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; novice_promotion_root_refund_review: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; usoc_lifecycle_execution: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; usoc_lifecycle_execution: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; usoc_validation_decision: PRESENT_IN_INITIAL_SNAPSHOT_ONLY; usoc_validation_decision: PRESENT_IN_INITIAL_SNAPSHOT_ONLY |

## Precondicions i recuperació

Cada fitxer necessita inventari actual, prova d’equivalència, dades compatibles, guards canònics i autorització dels efectes complets. MySQL DDL fa commits implícits: una interrupció no implica rollback. El lock del runner només serialitza runners.

Després d’un error: conservar el diagnòstic privat; aturar el procés; capturar estat de lectura de tots els objectes/dades del fitxer i ledger; revisar amb el propietari. No repetir DROP/UPDATE/CREATE, reparar dades o marcar aplicat manualment. Les proves natives de recuperació tenen evidències separades; aquest inventari no les executa ni les acredita.

## Casos que exigeixen una revisió específica

**`2026_10_02_000033_allow_usoc_course_change_execution.sql`**

- Replaces chk_usoc_lifecycle_operation by DROP CHECK plus ADD CHECK accepting CANCELLATION and COURSE_CHANGE; the replacement is prohibited under the current task.
- This is the first pending file. A later pure-DDL file cannot be treated as a permitted prefix by skipping it.
- The canonical first-block guard now requires the exact enforced predecessor CHECK and compatible operations. Missing or already upgraded CHECK remains blocked; qualification is manual review only, not recovery or permission.
- Continuation15 adds a separate bounded mode INSIDE MigrationRunner: exact source-SHA-bound additive recovery for empty governance/initial singleton only, full postflight before natural ledger record, no DROP/UPDATE/seeds. Ordinary-mode predecessor checks and original prohibited effects remain unchanged; this does not qualify all88 files or current hosting.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_04_000001_harden_uc010_version_governance.sql`**

- The canonical guard rejects pre-existing unregistered generated column, unique index, CHECK names or triggers and incompatible statuses. Schema-wide name visibility is qualified conservatively; no objects are adopted or replaced by the guard.
- This qualification does not authorize the original DROP/CREATE or supply canonical recovery for the initial incompatible snapshot. Owner routing remains separately unaccredited.
- Continuation15 adds a separate bounded mode INSIDE MigrationRunner: exact source-SHA-bound additive recovery for empty governance/initial singleton only, full postflight before natural ledger record, no DROP/UPDATE/seeds. Ordinary-mode predecessor checks and original prohibited effects remain unchanged; this does not qualify all88 files or current hosting.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_04_000002_harden_uc010_singleton_state.sql`**

- Persistent UPDATE adopts the unique pre-existing ACTIVE version into an empty ID=1 state pointer. It then adds a singleton CHECK and replaces the no-delete trigger.
- This is governance-state normalization, not a neutral structure-only operation or permission to activate a fiscal version. Review source state and partial UPDATE/DDL history.
- The first-block guard now checks selected singleton, pointer, lock and journal prerequisites and blocks NULL-to-ACTIVE adoption pending material reconciliation; it never performs that UPDATE or reconstructs governance history.
- Continuation15 adds a separate bounded mode INSIDE MigrationRunner: exact source-SHA-bound additive recovery for empty governance/initial singleton only, full postflight before natural ledger record, no DROP/UPDATE/seeds. Ordinary-mode predecessor checks and original prohibited effects remain unchanged; this does not qualify all88 files or current hosting.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`**

- CREATE coverage table and INSERT...SELECT from historical fact_rels/factura belong to one complete file; do not record the CREATE without the identity backfill.
- Source comments intentionally retain duplicate/unbound identities so UNIQUE/NOT NULL/CHECK/FK fail instead of silently discarding rows. Reuse HistoricalInvoiceLegacyCoveragePreflight before any DDL.
- Do not infer missing invoices from a number tuple or create historical invoices, CHARGE, AEAT records or new fiscal hashes here.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_08_000002_harden_uc010_single_activation.sql`**

- The canonical guard rejects an existing unregistered unique index and duplicate version activations. IF an interrupted DDL exists, it is not auto-adoptable.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_08_000003_normalize_uc010_declaration_status.sql`**

- Persistent UPDATE changes legacy declaration STATUS ACTIVE to APPROVED, between DROP of immutability triggers and their re-creation; ALTER also changes default and CHECK.
- This is non-atomic DROP/UPDATE/ALTER/CREATE. Validate approvals and the canonical guard; do not restore or replay triggers blindly after an error.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_08_000008_add_seed_migration_ledger.sql`**

- Creates the seed ledger. The canonical guard rejects a pre-existing seed ledger without a schema ledger entry; no manual seed/adoption ledger is permitted.
- MigrationRunner.migrate invokes seed() after migrations; this matrix does not provide or approve a seed-free execution mode.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_08_000011_normalize_uc010_legacy_active_lock.sql`**

- Persistent UPDATE sets LOCK_VERSION=1 only for ID=1, zero lock, non-null pointer and empty activation journal, after DROP of pointer validation trigger.
- Then CREATE restores stricter pointer semantics. Existing guard establishes the narrow legacy case; migration lock does not protect external writers and replay is not presumed safe.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_11_000002_add_commercial_course_invoice_coverage.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_11_000002_add_redsys_course_balance_lock.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_11_000002_course_redsys_fiscal_links.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_11_000003_course_receipt_invoice_allocations.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_12_000005_shared_receipt_fund_ownership.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_12_000006_create_enrollment_payment_flow_lock.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_12_000007_shared_verified_receipt_owner.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_12_000008_manual_shared_receipt_payer_source.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_12_000010_add_redsys_intent_revocation.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_12_000011_add_payment_link_source_block.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_12_000012_add_withdrawn_course_debt_authorization.sql`**

- Continuation19 qualifies this exact CREATE-only source through the same StructureAdditivePrefixGuard and canonical runner, not a separate executor. Absent=>original full CREATE; exact=>DO0; divergent=>REVIEW with no overwrite or business backfill.
- Full columns/order/types/charset/defaults/generated, indexes, FK parents/rules, enforced CHECKs, constraint collisions and trigger visibility are qualified. Creating structure proves no historical coverage, verified ownership, charge, debt, revocation or grant.
- Original selected prefix and source SHA remain bound; forecast of a missing earlier selected prerequisite is not execution authority. Canonical order/postflight/ledger must establish it before actual dependent CREATE.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_14_000000_prepare_web_invoice_relation_outbox.sql`**

- Static prelude sorts before uuid_compat and hardcodes child invoice UUID utf8mb4_unicode_ci. This produced a conditional FK3780 code hazard before continuation14, not an observed hosting error.
- Continuation14 reuses the existing guard before/after BOTH preludes and the historical000001 file. If any child is absent, this static prelude now requires a compatible unicode_ci parent before DDL; pre-existing children undergo the selected compatibility checks before the no-op/ledger entry.
- Readiness and runtime inspectors reuse this guard only when a handled family file is the first pending file. Selected checks do not prove complete schema equivalence (CHECK/default/index prefix/trigger metadata are outside that guard); no automatic recovery, reordering, SQL rewrite or global execution approval.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql`**

- Dynamic CREATE inherits the actual factura UUID charset/collation. The canonical guard checks parent and existing children before and after this file.
- It still sorts after the immutable static prelude. Continuation14 dispatches that earlier file to the same guard too; this does not authorize skipping it or changing the order, SQL bytes or canonical ledger.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_14_000001_add_web_invoice_relation_outbox.sql`**

- Historical static CREATE uses ascii/ascii_bin UUID. Continuation14 also dispatches this family file to the same existing guard; a compatible ascii parent is required if any child is absent, while both-existing children undergo the selected compatibility checks before no-op/ledger entry.
- This covers the file when it is first pending after recorded preludes; it does not assume earlier ledger entries prove current physical equivalence. No SQL bytes or hashes are changed, and complete schema equivalence or recovery remains unproven.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql`**

- The canonical runner uses UsocFundScopeMigrationGuard.executionSql, preserving immutable source SHA while inheriting invoice UUID collation for two added columns.
- Only the guard accepts an exactly completed ALTER after interruption as DO0. Partial UUID columns, constraint/index collisions or divergent metadata stay blocked; this is not a general ledger adoption rule.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_26_000002_uc087_academic_participant_capacity.sql`**

- Metadata-dependent widening of commercial_operation_party.NIF_CIF to at least30 preserves charset, collation, nullability, default and comment. Unsupported shapes or NO_BACKSLASH_ESCAPES fail PREPARE.
- Review saved pre/post metadata and exact existing rows. Do not roll back by shrinking a column; this does not change fiscal runtime identity limits or historical invoices.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_29_000001_reconcile_existing_dashboard_checks.sql`**

- Eight named CHECKs are added only when no CHECK of that name exists. Name presence alone does not establish an equivalent expression or enforcement; compare actual constraint definitions and incompatible rows.
- A collision with another constraint type fails. Do not sanitize existing data or infer successful prior file completion from the final diagnostic SELECT.
- Historical source review above is preserved. Current20 qualification and exact laboratory exceptions are separate; this note does not certify current hosting or authorize business effects.

**`2026_10_30_000001_widen_uc090_reviewer_action_code.sql`**

- Exact additive version after original88: enlarge only reviewer ACTION_CODE capacity30→64 with same charset/collation/nullability and complete physical contracts; preserve cells/PK/index/FK/CHECK. No grants, actor authorizations, charge, invoice or notification generated.
- Four existing consumer codes separately restored in the existing authorizer; widening alone does not approve any actor or bypass a business gate.

**`2026_10_30_000002_reconcile_registered_baseline_checks.sql`**

- Exact additive source90 after the preserved original88 and capacity89. The registered58 baseline declares68 CHECK occurrences across31 files; latest producers yield53 final constraints on19 tables. Ledger hashes alone do not prove their physical presence.
- Source90 contains53 conditional ADD CHECK literals. The known continuation20 lab has one exact constraint supplied by pending1 and52 missing; another target requires its own complete preflight, not an assumed52 ADDs.
- The shared canonical runner and closed SELECT-only guard qualify table/column metadata, final clause/ENFORCED state, schema-wide name collisions and all affected existing data before any ALTER. Absent and compatible: ADD; exact: no-op; divergent or NOT ENFORCED: REVIEW, with no DROP or row modification.
- The original147 SQL,58 ledger rows,88 source-only exports and current89 plan/notes remain unchanged. This repair does not establish global data correctness, invoice/payment authority, bank proof, document custody, hosting verification or an import/deployment authorization.
- CHECK metadata accepts only plain or one native quote-boundary serialization. A literal trailing backslash is divergent and cannot be erased into the canonical clause; current native regression proves refusal before any other ADD.

## UNKNOWN revisats amb evidència

Responsabilitat tècnica coneguda i consumidor present no acrediten un propietari funcional exclusiu o una decisió arquitectònica pendent. No s’infereix absència d’implementació.

**Pas 6 — `2026_10_08_000001_add_debt_claim_case.sql`**

Revisió tècnica: UC012 source224 and existing claim repository.

El dossier acredita la procedència224 i el consumidor actual, però conserva dos esquemes incompatibles140/224 i no acredita una resolució arquitectònica funcional única. Identificar el front no aprova aquell contracte.

Acció necessària: Contrastar la selecció canònica amb la revisió UC012 i registrar la resolució existent o el punt concret encara pendent; no aplicar ambdues definicions ni adjudicar-lo a UC011.

Evidència: [00-control/01-governanca/registre-decisions.md:2526](../../00-control/01-governanca/registre-decisions.md); [documentacio/04-casos-us/UC-012/00-inventari-estats-i-bloquejos.md:15](../../documentacio/04-casos-us/UC-012/00-inventari-estats-i-bloquejos.md); [documentacio/04-casos-us/UC-012/02-proves-evidencies-i-merge-gates.md:71](../../documentacio/04-casos-us/UC-012/02-proves-evidencies-i-merge-gates.md); [sif/database/migrations/2026_10_08_000001_add_debt_claim_case.sql:1](../../sif/database/migrations/2026_10_08_000001_add_debt_claim_case.sql); [sif/src/Repository/DebtClaimCaseRepository.php:57](../../sif/src/Repository/DebtClaimCaseRepository.php).

**Pas 10 — `2026_10_08_000002_add_notification_cancellation.sql`**

Revisió tècnica: UC012 source224 and shared notification outbox.

La cancel·lació nullable té font224 i consumidor compartit reals. L’arquitectura UC012 global encara no queda acreditada per aquelles fonts; metadades de cancel·lació no són una ordre d’anul·lar o enviar missatges.

Acció necessària: Revisar conjuntament amb el contracte UC012 del pas 6 i l’outbox compartit; conservar el límit entre metadades estructurals i accions operatives.

Evidència: [00-control/01-governanca/registre-decisions.md:2526](../../00-control/01-governanca/registre-decisions.md); [documentacio/04-casos-us/UC-012/00-inventari-estats-i-bloquejos.md:15](../../documentacio/04-casos-us/UC-012/00-inventari-estats-i-bloquejos.md); [documentacio/04-casos-us/UC-012/02-proves-evidencies-i-merge-gates.md:71](../../documentacio/04-casos-us/UC-012/02-proves-evidencies-i-merge-gates.md); [sif/database/migrations/2026_10_08_000002_add_notification_cancellation.sql:1](../../sif/database/migrations/2026_10_08_000002_add_notification_cancellation.sql); [sif/src/Service/NotificationOutboxDeliveryService.php:322](../../sif/src/Service/NotificationOutboxDeliveryService.php).

**Pas 25 — `2026_10_11_000001_add_sif_panel_dashboard.sql`**

Revisió tècnica: PR1410 canonical dashboard structure and existing dashboard consumer.

El contracte tècnic del dashboard i el perfil legacy estan acreditats, però aquesta auditoria no ha localitzat una atribució funcional específica. El nom panell no atribueix propietat a UC008.

Acció necessària: Recuperar o acreditar el front funcional del dashboard amb les decisions i consumidors existents; la qualificació tècnica 25 no el substitueix.

Evidència: [00-control/01-governanca/EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18.md:3](../../00-control/01-governanca/EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18.md); [00-control/01-governanca/EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18.md:23](../../00-control/01-governanca/EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18.md); [sif/src/Database/SifUnregisteredDashboardSchemaGuard.php:20](../../sif/src/Database/SifUnregisteredDashboardSchemaGuard.php); [sif/database/migrations/2026_10_11_000001_add_sif_panel_dashboard.sql:1](../../sif/database/migrations/2026_10_11_000001_add_sif_panel_dashboard.sql); [sif/src/Service/DashboardNotificationService.php:151](../../sif/src/Service/DashboardNotificationService.php).

**Pas 32 — `2026_10_12_000006_create_enrollment_payment_flow_lock.sql`**

Revisió tècnica: Shared UC014/UC006 payment-flow concurrency consumers.

El DDL del mutex i els consumidors CURS/manual compartit estan acreditats. No s’ha acreditat un propietari funcional exclusiu del mutex transversal, ni se’n dedueix un delnom o de la PR144 històrica.

Acció necessària: Coordinar la revisió del contracte compartit amb els consumidors UC014/UC006; conservar la serialització per inscripció sense inventar un migrador, saldo o autoritat de negoci.

Evidència: [00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md:3](../../00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md); [00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md:24](../../00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md); [00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md:368](../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md); [documentacio/04-casos-us/UC-006/09-manual-shared-existing-invoice-2026-10-12.md:12](../../documentacio/04-casos-us/UC-006/09-manual-shared-existing-invoice-2026-10-12.md); [sif/database/migrations/2026_10_12_000006_create_enrollment_payment_flow_lock.sql:1](../../sif/database/migrations/2026_10_12_000006_create_enrollment_payment_flow_lock.sql); [sif/src/Repository/EnrollmentPaymentFlowLockRepository.php:18](../../sif/src/Repository/EnrollmentPaymentFlowLockRepository.php); [sif/src/Service/ManualSharedExistingInvoicePaymentService.php:258](../../sif/src/Service/ManualSharedExistingInvoicePaymentService.php); [sif/src/Service/RedsysCoursePaymentIntentService.php:643](../../sif/src/Service/RedsysCoursePaymentIntentService.php).

**Pas 43 — `2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql`**

Revisió tècnica: PR1410 dynamic UUID compatibility companion guard.

El prelude dinàmic i el guard compartit tenen responsabilitat tècnica acreditada. No és el prelude estàtic d’origen UC013, ni l’outbox històric 45; aquesta equivalència no pot acreditar-ne propietari funcional.

Acció necessària: Mantenir el routing tècnic del company dinàmic separat i acreditar el front funcional des de la procedència exacta del fitxer; no atribuir-lo a UC011 o al prelude estàtic per semblança.

Evidència: [00-control/01-governanca/EXEC-MIGRACIO-GUARDS-EFECTES-LATERALS-2026-10-29-14.md:34](../../00-control/01-governanca/EXEC-MIGRACIO-GUARDS-EFECTES-LATERALS-2026-10-29-14.md); [documentacio/04-casos-us/UC-009/2026-10-26-reconciliacio-main-runtime.md:18](../../documentacio/04-casos-us/UC-009/2026-10-26-reconciliacio-main-runtime.md); [sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql:1](../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql); [sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php:12](../../sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php).

**Pas 88 — `2026_10_29_000001_reconcile_existing_dashboard_checks.sql`**

Revisió tècnica: PR1410 exact dashboard final-CHECK reconciliation.

L’addició exacta dels vuit CHECK finals té contracte tècnic 1410. Aquest fet no resol l’atribució funcional del dashboard del pas 25 ni converteix el perfil legacy en aplicació autoritzada.

Acció necessària: Conservar l’evidència tècnica 88 i completar l’atribució funcional juntament amb 25; cap adopció de ledger ni aprovació de contingut de negoci.

Evidència: [00-control/01-governanca/EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18.md:3](../../00-control/01-governanca/EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18.md); [00-control/01-governanca/EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18.md:23](../../00-control/01-governanca/EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18.md); [sif/src/Database/SifUnregisteredDashboardSchemaGuard.php:20](../../sif/src/Database/SifUnregisteredDashboardSchemaGuard.php); [sif/database/migrations/2026_10_29_000001_reconcile_existing_dashboard_checks.sql:1](../../sif/database/migrations/2026_10_29_000001_reconcile_existing_dashboard_checks.sql); [sif/src/Service/DashboardNotificationService.php:151](../../sif/src/Service/DashboardNotificationService.php).

[Procediment del compositor](MIGRACIO-SIF-MATRIU-EFECTES-2026-10-29.md). Sense migració real, adopció del ledger o certificació global.
