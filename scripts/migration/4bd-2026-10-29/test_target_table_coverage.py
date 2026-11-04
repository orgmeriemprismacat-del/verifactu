"""Pure target-inventory/count-SQL checks; no rows, SQL or DB connections."""
from pathlib import Path
import copy
import hashlib
import json
import re
import tempfile
import unittest

import build_table_migration_plan as plan


def table(name,state='PHYSICAL',origin=None):
    return plan.create_definition('CREATE TABLE '+name+' (ID INT NOT NULL PRIMARY KEY, VALUE VARCHAR(20) NULL)',
                                  state,origin)[1]


class TargetTableInventory(unittest.TestCase):
    def setUp(self):
        self.folder=tempfile.TemporaryDirectory();self.addCleanup(self.folder.cleanup)
        self.repo=Path(self.folder.name);(self.repo/'decision.md').write_text('Reviewed source-copy rule.\n')
        self.sources={'gestio':{'tables':{'original':table('original')}}}
        self.targets={'web_dev':{'tables':{'original':table('original')}}}
        self.component={'source_rules':[{
            'source':'gestio.original','classification':'COPY','targets':['web_dev.original'],
            'decision_evidence':[{'path':'decision.md'}],
            'historical_policy':'Preserve original IDs and values; do not overwrite a divergent row.',
            'field_rules':[{'source_fields':['ID','VALUE'],'target':'web_dev.original',
                'target_fields':['ID','VALUE'],'status':'IMPLEMENTED',
                'implementation':'existing_copy.py'}]}]}

    def compile(self):
        return plan.compile_plan(self.sources,self.targets,[('test.json',self.component)],repo=self.repo)

    def test_every_target_is_represented_including_unknown_existing_and_pending(self):
        self.targets['web_dev']['tables'].update({'unmapped':table('unmapped'),
            'future':table('future','DDL_PENDING','web/database/migrations/future.sql')})
        result=self.compile();inventory=result['target_table_coverage']
        self.assertEqual(result['counts']['source_tables_classified'],1)
        self.assertEqual(result['blocker_codes'],[])
        self.assertTrue(result['complete_source_classification'])
        self.assertEqual(inventory['counts']['target_tables_expected'],3)
        self.assertEqual(inventory['counts']['target_tables_represented'],3)
        self.assertEqual(inventory['counts']['coverage_known'],1)
        self.assertEqual(inventory['counts']['owner_data_review_required'],2)
        self.assertTrue(inventory['complete_target_inventory'])
        self.assertFalse(inventory['complete_target_disposition'])
        records={row['target']:row for row in inventory['rows']}
        self.assertEqual(records['web_dev.unmapped']['coverage_status'],'OWNER_DATA_REVIEW_REQUIRED')
        self.assertEqual(records['web_dev.future']['schema_state'],'DDL_PENDING')
        self.assertEqual(records['web_dev.future']['definition_sources'],['web/database/migrations/future.sql'])
        self.assertEqual(records['web_dev.original']['source_routes'][0]['implementations'],['existing_copy.py'])

    def test_column_policy_is_visible_but_never_covers_an_unmapped_table(self):
        self.targets['web_dev']['tables']['future']=table('future','DDL_PENDING')
        self.component['new_tables_policy']=[{'target':'web_dev.future.VALUE',
            'history_policy':'HISTORICAL_NULL_WITHOUT_ORIGINAL_EVIDENCE'}]
        inventory=self.compile()['target_table_coverage'];record=inventory['rows'][0]
        self.assertEqual(record['target'],'web_dev.future')
        self.assertEqual(record['column_policies'][0]['column'],'VALUE')
        self.assertEqual(record['table_policies'],[])
        self.assertFalse(record['coverage_known'])
        self.assertIn('TARGET_TABLE_DATA_POLICY_REVIEW:web_dev.future',inventory['owner_review_codes'])

    def test_table_pattern_covers_exactly_its_matched_tables(self):
        self.targets['web_dev']['tables'].update({name:table(name,'DDL_PENDING')
            for name in ('uc130_one','uc130_two','other_future')})
        self.component['new_tables_policy']=[{'target':'web_dev.uc130_*',
            'history_policy':'NO_AUTOMATIC_HISTORICAL_SPLIT'}]
        inventory=self.compile()['target_table_coverage'];records={row['target']:row for row in inventory['rows']}
        self.assertEqual(inventory['counts']['coverage_known'],3)
        self.assertTrue(records['web_dev.uc130_one']['coverage_known'])
        self.assertEqual(records['web_dev.uc130_two']['coverage_status'],'EXPLICIT_TABLE_POLICY')
        self.assertFalse(records['web_dev.other_future']['coverage_known'])

    def test_empty_or_missing_history_policy_is_not_a_whole_table_disposition(self):
        self.targets['web_dev']['tables']['future']=table('future')
        for policy in ({'target':'web_dev.future'}, {'target':'web_dev.future','history_policy':' '}):
            with self.subTest(policy=policy):
                self.component['new_tables_policy']=[policy]
                row=self.compile()['target_table_coverage']['rows'][0]
                self.assertFalse(row['coverage_known'])

    def test_runtime_like_names_and_defaults_do_not_infer_empty_or_complete(self):
        self.targets['web_dev']['tables']['notification_outbox']=plan.create_definition(
            "CREATE TABLE notification_outbox (ID INT AUTO_INCREMENT PRIMARY KEY, STATE VARCHAR(20) DEFAULT 'PENDING')",
            'DDL_PENDING')[1]
        row=self.compile()['target_table_coverage']['rows'][0]
        self.assertEqual(row['target'],'web_dev.notification_outbox')
        self.assertEqual(row['coverage_status'],'OWNER_DATA_REVIEW_REQUIRED')
        self.assertIsNone(row['row_counts'])
        self.assertFalse(row['all_data_migrated'])
        self.assertFalse(row['historical_empty_state_inferred'])

    def test_explicit_no_backfill_policy_does_not_prove_current_row_state(self):
        self.component['new_tables_policy']=[{'target':'web_dev.original','history_policy':'NO_HISTORICAL_BACKFILL'}]
        result=self.compile();inventory=result['target_table_coverage'];row=inventory['rows'][0]
        self.assertEqual(row['coverage_status'],'EXPLICIT_SOURCE_ROUTE_AND_TABLE_POLICY')
        self.assertTrue(inventory['complete_target_disposition'])
        self.assertFalse(inventory['all_data_migrated'])
        self.assertFalse(inventory['row_counts_collected'])
        self.assertFalse(row['historical_empty_state_inferred'])
        self.assertEqual(row['data_status'],'NOT_ASSESSED_METADATA_ONLY')
        self.assertFalse(result['application_allowed'])

    def test_owner_handoff_retains_owner_status_and_does_not_claim_import(self):
        self.component['source_rules'][0]['classification']='OWNER_HANDOFF'
        row=self.compile()['target_table_coverage']['rows'][0]
        self.assertTrue(row['coverage_known'])
        self.assertEqual(row['source_routes'][0]['preparation_status'],'OWNER_CONTROLLED_REVIEW')
        self.assertFalse(row['all_data_migrated'])

    def test_retired_intranet_has_exact_preservation_policy_without_copy_or_empty_inference(self):
        configured=json.loads((plan.HERE/'audit_components/gestio_admin.json').read_text())
        policies=[item for item in configured['new_tables_policy']
                  if item['target']=='gestio_dev.intranet']
        self.assertEqual(len(policies),1)
        excluded=[item for item in configured['source_rules'] if item['source']=='gestio.intranet']
        self.assertEqual(len(excluded),1)
        self.assertEqual((excluded[0]['classification'],excluded[0]['targets']),('EXCLUDE',[]))
        self.assertEqual(policies[0]['history_policy'],'PRESERVE_EXISTING_ONLY_NO_LEGACY_SYNTHESIS')
        decision='00-control/01-governanca/EXEC-MIGRACIO-INTRANET-ANTIGA-FORA-CIRCUIT-2026-10-29-04.md'
        self.assertEqual([item['path'] for item in policies[0]['evidence']],[decision])
        evidence=self.repo/decision;evidence.parent.mkdir(parents=True)
        evidence.write_bytes((plan.REPO/decision).read_bytes())
        self.targets['gestio_dev']={'tables':{'intranet':table('intranet'),
                                            'other':table('other')}}
        self.targets['intra_dev']={'tables':{'intranet':table('intranet')}}
        before=self.compile()
        self.component['new_tables_policy']=copy.deepcopy(policies)
        after=self.compile()
        self.assertEqual(before['counts'],after['counts'])
        old={row['target']:row for row in before['target_table_coverage']['rows']}
        new={row['target']:row for row in after['target_table_coverage']['rows']}
        self.assertEqual(set(old),set(new))
        self.assertEqual([name for name in old if old[name]!=new[name]],['gestio_dev.intranet'])
        self.assertEqual(old['gestio_dev.intranet']['coverage_status'],'OWNER_DATA_REVIEW_REQUIRED')
        row=new['gestio_dev.intranet']
        self.assertEqual(row['coverage_status'],'EXPLICIT_TABLE_POLICY')
        self.assertTrue(row['coverage_known'])
        self.assertEqual(row['source_routes'],[])
        self.assertEqual(row['schema_state'],'PHYSICAL')
        self.assertIsNone(row['row_counts'])
        self.assertEqual(row['data_status'],'NOT_ASSESSED_METADATA_ONLY')
        self.assertFalse(row['historical_empty_state_inferred'])
        self.assertFalse(row['all_data_migrated'])
        self.assertFalse(after['application_allowed'])
        self.assertFalse(after['target_table_coverage']['complete_target_disposition'])

    def test_new_target_cannot_disappear_behind_complete_source_classification(self):
        before=self.compile()
        self.targets['sif_dev']={'tables':{'unclassified':table('unclassified','DDL_PENDING')}}
        after=self.compile()
        self.assertEqual(before['counts'],after['counts'])
        self.assertTrue(after['complete_source_classification'])
        self.assertFalse(after['target_table_coverage']['complete_target_disposition'])
        self.assertEqual(after['target_table_coverage']['counts']['by_schema']['sif_dev'],
            {'target_tables':1,'coverage_known':0,'owner_data_review_required':1})

    def test_definition_sources_include_pending_columns_on_existing_tables(self):
        self.targets['web_dev']['tables']['original']['columns']['VALUE']['definition_sources']=['web/add.sql']
        row=self.compile()['target_table_coverage']['rows'][0]
        self.assertEqual(row['definition_sources'],['web/add.sql'])

    def test_inventory_does_not_mutate_catalogs_or_source_rules(self):
        before=copy.deepcopy((self.sources,self.targets,self.component))
        result=self.compile()
        self.assertEqual((self.sources,self.targets,self.component),before)
        result['target_table_coverage']['rows'][0]['primary_key'].append('INVENTED')
        self.assertEqual(self.targets['web_dev']['tables']['original']['primary_key'],['ID'])

    def test_markdown_separates_source_classification_and_target_data_coverage(self):
        self.targets['web_dev']['tables']['future']=table('future','DDL_PENDING')
        text=plan.render_markdown(self.compile())
        self.assertIn('Taules: 1/1. Camps: 2/2.',text)
        self.assertIn('2/2 taules representades',text)
        self.assertIn('OWNER_DATA_REVIEW_REQUIRED',text)
        self.assertIn('Una política de columna no classifica tota la taula',text)


    def existing_technical_policies(self):
        policies=[]
        for name in ('economic.json','web_content.json'):
            component=json.loads((plan.HERE/'audit_components'/name).read_text())
            policies.extend(item for item in component['new_tables_policy']
                            if item.get('existing_authority_recorded') is True
                            and item.get('technical_disposition_checkpoint') not in ('C39','C43'))
        return policies

    def test_existing_technical_policies_keep_exact_narrow_scope_and_no_data_approval(self):
        policies=self.existing_technical_policies()
        expected={
            'sif_dev.sif_schema_migration','sif_dev.sif_seed_migration',
            'sif_dev.course_change_event_legacy_20260915',
            'sif_dev.web_invoice_relation_outbox','sif_dev.web_invoice_relation_projection_event',
            'sif_dev.sif_legacy_summary_projection','sif_dev.sif_legacy_summary_projection_item',
            'sif_dev.sif_legacy_summary_projection_event','sif_dev.sif_legacy_summary_revision',
            'web_dev.idpag_sequence','web_dev.fact_relation_maintenance_event',
            'web_dev.sif_legacy_summary_state','web_dev.sif_legacy_summary_history',
            'web_dev.web_sif_integration_outbox'}
        self.assertEqual({item['target'] for item in policies},expected)
        self.assertEqual(len(policies),14)
        for item in policies:
            with self.subTest(target=item['target']):
                self.assertNotIn('*',item['target'])
                self.assertTrue(item['history_policy'])
                self.assertTrue(item['responsible_existing_mechanism'])
                for flag in ('new_population_approval_granted','historical_direct_copy_allowed',
                             'automatic_data_write_allowed','approved_empty_state',
                             'current_rows_verified','data_reconciliation_complete','application_allowed'):
                    self.assertIs(item[flag],False)
        ledger=next(item for item in policies if item['target']=='sif_dev.sif_schema_migration')
        self.assertEqual(ledger['responsible_existing_mechanism'],'sif/src/Database/MigrationRunner.php')

    def test_existing_technical_authority_quotes_are_literal_and_cover_the_named_target(self):
        for item in self.existing_technical_policies():
            with self.subTest(target=item['target']):
                snippets=[]
                for evidence in item['evidence']:
                    content=(plan.REPO/evidence['path']).read_text()
                    self.assertIn(evidence['anchor_or_quote'],content)
                    snippets.append(content)
                self.assertTrue(any(item['target'].split('.',1)[1] in text for text in snippets))

    def test_current_catalog_and_historical_annotations_keep_only_exact_policy_closures(self):
        document=json.loads((plan.HERE/'table_migration_plan.json').read_text())
        folder=plan.REPO/'documentacio/05-bases-de-dades/diagnostics/migracio_comptes_destins_2026_10_31'
        catalog=json.loads((folder/'target_table_coverage.json').read_text())
        annotations=json.loads((folder/'target_population_review.json').read_text())
        self.assertEqual(document['target_table_coverage'],catalog)
        self.assertEqual(catalog['counts']['target_tables_expected'],302)
        self.assertEqual(catalog['counts']['coverage_known'],302)
        self.assertEqual(catalog['counts']['owner_data_review_required'],0)
        self.assertEqual(len(document['new_tables_policy']),202)
        self.assertEqual(len(annotations['rows']),170)
        current=[row for row in annotations['rows'] if 'current_catalog_disposition_C38' in row]
        self.assertEqual({row['target'] for row in current},
                         {row['target'] for row in self.existing_technical_policies()})
        self.assertEqual(annotations['current_executable_coverage'],{
            'target_tables_expected':302,'coverage_known':302,'owner_data_review_required':0})
        for row in current:
            self.assertFalse(row['population_policy_approved'])
            self.assertFalse(row['current_rows_verified'])
            self.assertFalse(row['approved_empty_state'])
            self.assertFalse(row['application_allowed'])
            disposition=row['current_catalog_disposition_C38']
            self.assertEqual(disposition['coverage_status'],'EXPLICIT_TABLE_POLICY')
            self.assertFalse(disposition['owner_population_review_pending'])
            for key in ('new_population_approval_granted','historical_direct_copy_allowed',
                        'automatic_data_write_allowed','approved_empty_state','current_rows_verified',
                        'data_reconciliation_complete','application_allowed'):
                self.assertFalse(disposition[key])
        for schema in ('web_dev','gestio_dev','intra_dev','sif_dev'):
            self.assertEqual((folder/(schema+'_exact_counts_readonly.sql')).read_text(),
                             plan.render_target_counts_sql(document,schema))

    def test_recognized_technical_policies_leave_other_targets_and_values_unapproved(self):
        policies=self.existing_technical_policies()
        for item in policies:
            schema,name=item['target'].split('.',1)
            self.targets.setdefault(schema,{'tables':{}})['tables'][name]=table(name,'DDL_PENDING')
            for evidence in item['evidence']:
                path=self.repo/evidence['path'];path.parent.mkdir(parents=True,exist_ok=True)
                path.write_bytes((plan.REPO/evidence['path']).read_bytes())
        unrelated=('web_dev.usoc_enrollment_quote_revocation',
                   'sif_dev.web_invoice_relation_unreviewed_future','sif_dev.fiscal_queue')
        for target in unrelated:
            schema,name=target.split('.',1)
            self.targets.setdefault(schema,{'tables':{}})['tables'][name]=table(name,'DDL_PENDING')
        before=self.compile()
        self.component['new_tables_policy']=copy.deepcopy(policies)
        after=self.compile();inventory=after['target_table_coverage']
        self.assertEqual(before['counts'],after['counts'])
        self.assertEqual(inventory['counts']['coverage_known'],15)
        self.assertEqual(inventory['counts']['owner_data_review_required'],3)
        self.assertFalse(inventory['complete_target_disposition'])
        rows={item['target']:item for item in inventory['rows']}
        for target in unrelated:
            self.assertEqual(rows[target]['coverage_status'],'OWNER_DATA_REVIEW_REQUIRED')
            self.assertEqual(rows[target]['table_policies'],[])
        for item in policies:
            row=rows[item['target']]
            self.assertEqual(row['coverage_status'],'EXPLICIT_TABLE_POLICY')
            self.assertEqual(row['source_routes'],[])
            self.assertIsNone(row['row_counts'])
            self.assertEqual(row['data_status'],'NOT_ASSESSED_METADATA_ONLY')
            self.assertFalse(row['historical_empty_state_inferred'])
            self.assertFalse(row['all_data_migrated'])
        self.assertFalse(after['application_allowed'])


    def test_c39_preserves_all_95_source_field_rules_and_46_prior_policy_meanings(self):
        def semantics(value):
            if isinstance(value,dict):
                return {key:semantics(item) for key,item in value.items()
                        if key not in ('line','line_start','line_end','anchor_or_quote')}
            if isinstance(value,list):
                return [semantics(item) for item in value]
            if isinstance(value,str):
                return value.replace('web/app/','web/').replace('web/public/ajax/','web/ajax/')
            return value
        expected={
            'source_rules':'fb87d127a06ed7eea5cfbc6b9a908c1bc82a228f50cdd14b7bae91ff51fc722a',
            'new_tables_policy':'222b1f9abf0d77e7dc60f9035fa2980dd3fe169e2206c0d77bf8e7038c8d41ef'}
        for key,digest in expected.items():
            actual={name:semantics([item for item in json.loads(
                        (plan.HERE/'audit_components'/name).read_text())[key]
                        if item.get('technical_disposition_checkpoint')not in ('C39','C43')])
                    for name in sorted(plan.COMPONENTS)}
            canonical=json.dumps(actual,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()
            self.assertEqual(hashlib.sha256(canonical).hexdigest(),digest)

    def c39_technical_policies(self):
        return [item for name in plan.COMPONENTS
                for item in json.loads((plan.HERE/'audit_components'/name).read_text())['new_tables_policy']
                if item.get('technical_disposition_checkpoint') == 'C39']

    def test_c39_closes_only_exact_155_technical_dispositions_and_never_data_approvals(self):
        expected = set("""sif_dev.academic_economic_state_event
sif_dev.academic_reconciliation_item
sif_dev.address_validation_case
sif_dev.aeat_submission_attempt
sif_dev.aeat_worker_state
sif_dev.backup_restore_evidence
sif_dev.billing_profile_history
sif_dev.capacity_reservation
sif_dev.commercial_operation_line
sif_dev.commercial_operation_line_recipient
sif_dev.commercial_operation_party
sif_dev.communication_consent
sif_dev.communication_consent_event
sif_dev.course_change_economic_movement
sif_dev.course_change_enrollment_lock
sif_dev.course_change_event
sif_dev.course_change_fiscal_effect
sif_dev.course_change_phase_event
sif_dev.course_payment_fiscal_allocation
sif_dev.course_payment_fiscal_link
sif_dev.credit_balance
sif_dev.debt_claim_case
sif_dev.debt_claim_event
sif_dev.discount_evidence
sif_dev.discount_evidence_access_grant
sif_dev.discount_evidence_hold
sif_dev.discount_evidence_work
sif_dev.discount_validation
sif_dev.document_job
sif_dev.edition_lifecycle_event
sif_dev.edition_operation_impact
sif_dev.electronic_invoice_delivery
sif_dev.enrollment_cancellation_case
sif_dev.enrollment_cancellation_case_revision
sif_dev.enrollment_cancellation_event
sif_dev.enrollment_fund_movement_provenance
sif_dev.enrollment_import_item
sif_dev.enrollment_import_run
sif_dev.enrollment_payment_flow_lock
sif_dev.errors_verifactu
sif_dev.external_identity_link
sif_dev.fact_relation_maintenance_command
sif_dev.fact_rels_context
sif_dev.factura_registre_control
sif_dev.fiscal_audit_grant
sif_dev.fiscal_audit_grant_invoice
sif_dev.fiscal_chain_state
sif_dev.fiscal_document_access
sif_dev.fiscal_document_access_grant
sif_dev.fiscal_document_identity_binding
sif_dev.fiscal_export
sif_dev.fiscal_export_access
sif_dev.fiscal_queue
sif_dev.fiscal_sequence
sif_dev.group_school_payer_assumption
sif_dev.identity_conflict_case
sif_dev.internal_api_request
sif_dev.invoice_before_payment_coverage
sif_dev.legacy_reconciliation_command
sif_dev.manual_bank_human_review
sif_dev.manual_first_fraction_attested_receipt
sif_dev.manual_shared_receipt_payer_source
sif_dev.master_data_change_request
sif_dev.notification_delivery_attempt
sif_dev.notification_outbox
sif_dev.novice_promotion_application
sif_dev.novice_promotion_application_transfer
sif_dev.novice_promotion_code_outbox
sif_dev.novice_promotion_derived_application
sif_dev.novice_promotion_derived_balance
sif_dev.novice_promotion_email_challenge
sif_dev.novice_promotion_grant
sif_dev.novice_promotion_root_refund_recovery
sif_dev.novice_promotion_root_refund_review
sif_dev.novice_promotion_verified_recipient
sif_dev.novice_secretary_decision_journal
sif_dev.operation_line_invoice_link
sif_dev.operational_event
sif_dev.payment_action_event
sif_dev.payment_external_receipt_claim
sif_dev.payment_link
sif_dev.payment_link_source_block
sif_dev.personal_data_change_request
sif_dev.reconciliation_item
sif_dev.reconciliation_run
sif_dev.redsys_callback_queue
sif_dev.redsys_course_balance_lock
sif_dev.redsys_payment_intent_revocation
sif_dev.redsys_signed_callback_evidence
sif_dev.redsys_verified_intent_retirement
sif_dev.shared_receipt_fund_ownership
sif_dev.shared_receipt_verified_owner
sif_dev.shared_recipient_payment_request
sif_dev.sif_audit_event
sif_dev.sif_dashboard_alert_rule
sif_dev.sif_dashboard_user_preference
sif_dev.sif_declaration
sif_dev.sif_incident_action
sif_dev.sif_incident_atomic_command
sif_dev.sif_incident_command_actor
sif_dev.sif_incident_command_binding
sif_dev.sif_panel_notification
sif_dev.sif_panel_notification_target
sif_dev.sif_panel_notification_user_state
sif_dev.sif_version
sif_dev.sif_version_activation
sif_dev.sif_version_state
sif_dev.uc020b_operation_request_grant
sif_dev.uc023_fiscal_approval
sif_dev.uc090_family_contract_scope
sif_dev.uc090_family_fiscal_allocation
sif_dev.uc090_family_notification_contact
sif_dev.uc090_family_notification_outbox
sif_dev.uc090_family_notification_reconciliation
sif_dev.uc090_family_payer_case
sif_dev.uc090_family_payer_lot_reservation
sif_dev.uc090_family_refund_attestation
sif_dev.uc090_family_settlement_outcome
sif_dev.uc090_grant_intake_link
sif_dev.uc090_late_discount_choice
sif_dev.uc090_notification_outbox
sif_dev.uc090_payer_consent
sif_dev.uc090_payer_context
sif_dev.uc090_payer_mandate
sif_dev.uc090_postpayment_approved_price
sif_dev.uc090_postpayment_commercial_approval
sif_dev.uc090_postpayment_coverage
sif_dev.uc090_postpayment_price_authority
sif_dev.uc090_postpayment_proof_attachment
sif_dev.uc090_postpayment_proof_decision
sif_dev.uc090_postpayment_proof_upload
sif_dev.uc090_postpayment_reviewed_proof
sif_dev.uc090_postpayment_reviewer_grant
sif_dev.uc090_postpayment_rule_registry
sif_dev.uc090_refund_attested_confirmation
sif_dev.usoc_financing_case
sif_dev.usoc_lifecycle_execution
sif_dev.usoc_validation_decision
sif_dev.withdrawn_course_debt_authorization
sif_dev.withdrawn_course_debt_link_cancellation
web_dev.course_enrollment_attempt_journal
web_dev.discount_documentary_acceptance
web_dev.discount_documentary_projection
web_dev.estat
web_dev.group_enrollment_attempts
web_dev.uc002_payment_note_command
web_dev.uc002_payment_note_outbox
web_dev.uc020b_pending_enrollment_request
web_dev.uc020b_web_projection_receipt
web_dev.uc091_group_quote_snapshot
web_dev.uc107_confirmation_reissue_audit
web_dev.uc107_enrollment_receipt
web_dev.usoc_enrollment_quote_revocation
web_dev.usoc_secretary_denial_offer
web_dev.web_sif_resource_link""".split())
        policies = self.c39_technical_policies()
        self.assertEqual(len(policies),155)
        self.assertEqual({item['target'] for item in policies},expected)
        for item in policies:
            with self.subTest(target=item['target']):
                self.assertNotIn('*',item['target'])
                self.assertTrue(item['existing_authority_recorded'])
                self.assertTrue(item['no_synthetic_historical_rows'])
                self.assertTrue(item['technical_disposition_is_not_population_or_activation_approval'])
                for flag in ('new_population_approval_granted','historical_direct_copy_allowed',
                             'automatic_data_write_allowed','approved_empty_state',
                             'current_rows_verified','data_reconciliation_complete','application_allowed'):
                    self.assertIs(item[flag],False)
                self.assertEqual(item['pinned_snapshot_state']['scope'],
                                 'PINNED_EXPORT_NOT_LIVE_DATABASE_OR_POST_MIGRATION')

    def test_c39_existing_81_preserve_populated_rows_and_separate_uc010_normalization(self):
        rows = {item['target']:item for item in self.c39_technical_policies()
                if item['disposition_kind']=='EXISTING_TARGET_PRESERVATION'}
        self.assertEqual(len(rows),81)
        sif = [v for k,v in rows.items() if k.startswith('sif_dev.')]
        self.assertEqual(len(sif),79)
        self.assertEqual(sum(item['pinned_snapshot_state']['snapshot_rows'] for item in sif),749050)
        self.assertEqual(sum(item['pinned_snapshot_state']['snapshot_rows']==0 for item in sif),62)
        normalized = {key for key,value in rows.items() if value['canonical_normalization_review_required']}
        self.assertEqual(normalized,{'sif_dev.sif_declaration','sif_dev.sif_version_state'})
        for item in rows.values():
            self.assertTrue(item['pinned_snapshot_state']['physical_table_present'])
            self.assertIn('::audit_preservation',item['responsible_existing_mechanism'])
        self.assertEqual(rows['web_dev.web_sif_resource_link']['pinned_snapshot_state']['snapshot_rows'],118484)
        shadow=rows['web_dev.estat']
        self.assertEqual(shadow['pinned_snapshot_state']['snapshot_rows'],0)
        self.assertIn('GESTIO_IS_ADMINISTRATIVE_MASTER',shadow['history_policy'])
        self.assertFalse(shadow['approved_empty_state'])

    def test_c39_absent_runtime_has_exact_ddl_and_actual_producer_or_explicit_authority_boundary(self):
        policies = self.c39_technical_policies()
        runtime = [item for item in policies if item['disposition_kind']!='EXISTING_TARGET_PRESERVATION']
        self.assertEqual(len(runtime),74)
        self.assertEqual(sum(item['canonical_producer_implemented'] for item in runtime),68)
        external = {item['target'] for item in runtime if not item['canonical_producer_implemented']}
        self.assertEqual(external,{
            'sif_dev.discount_evidence_hold','sif_dev.shared_receipt_verified_owner',
            'sif_dev.uc020b_operation_request_grant','sif_dev.uc090_postpayment_reviewer_grant',
            'sif_dev.uc090_postpayment_rule_registry','web_dev.usoc_enrollment_quote_revocation'})
        for item in runtime:
            with self.subTest(target=item['target']):
                table_name=item['target'].split('.',1)[1]
                self.assertFalse(item['pinned_snapshot_state']['physical_table_present'])
                self.assertIsNone(item['pinned_snapshot_state']['snapshot_rows'])
                self.assertFalse(item['historical_legacy_backfill_required'])
                self.assertFalse(item['runtime_activation_allowed'])
                quotes='\n'.join(ref['anchor_or_quote'] for ref in item['evidence'])
                self.assertRegex(quotes,r'CREATE TABLE(?: IF NOT EXISTS)? `?'+table_name+r'`?\s*\(')
                self.assertIn('Una taula nova de runtime no implica un backfill històric obligatori.',quotes)
                if item['canonical_producer_implemented']:
                    self.assertIn('INSERT',item['producer_evidence']['anchor_or_quote'].upper())
                    self.assertIn(table_name,item['producer_evidence']['anchor_or_quote'])
                    self.assertTrue(item['execution_chain_evidence'])
                else:
                    self.assertTrue(item['owner_runtime_provisioning_pending_before_activation'])
        hold=next(item for item in runtime if item['target']=='sif_dev.discount_evidence_hold')
        self.assertEqual(hold['history_policy'],'ABSENT_INACTIVE_DDL_NO_LEGACY_BACKFILL_NO_PROVISION_AUTHORITY')
        self.assertTrue(hold['producer_authority_unestablished'])
        self.assertFalse(hold['canonical_producer_implemented'])
        self.assertIn('does not prolong','\n'.join(e['anchor_or_quote'] for e in hold['evidence']))

    def test_c39_all_named_authority_excerpts_are_literal_and_no_private_row_identifiers_exported(self):
        for item in self.c39_technical_policies():
            with self.subTest(target=item['target']):
                snippets=[]
                for evidence in item['evidence']:
                    content=(plan.REPO/evidence['path']).read_text()
                    self.assertIn(evidence['anchor_or_quote'],content)
                    snippets.append(evidence['anchor_or_quote'])
                table_name=item['target'].split('.',1)[1]
                self.assertTrue(any(re.search(r'\b'+table_name+r'\b',snippet) for snippet in snippets))
                public=json.dumps(item)
                self.assertNotIn('private_snapshot_ordered_row_fingerprint',public)
                self.assertNotIn('/workspace/',public)

    def test_c39_current_overlay_keeps_historical_170_annotations_and_c38_checkpoint(self):
        folder=plan.REPO/'documentacio/05-bases-de-dades/diagnostics/migracio_comptes_destins_2026_10_31'
        old=json.loads((folder/'target_population_closure_c38.json').read_text())
        current=json.loads((folder/'target_population_closure_c39.json').read_text())
        annotations=json.loads((folder/'target_population_review.json').read_text())
        self.assertEqual((old['current_known_targets'],old['remaining_review_targets']),(146,155))
        self.assertEqual((current['current_known_targets'],current['remaining_technical_disposition_review_targets']),(301,0))
        self.assertEqual(current['technical_policy_gaps_closed'],155)
        self.assertEqual(len(annotations['rows']),170)
        changed=[row for row in annotations['rows'] if 'current_catalog_disposition_C39' in row]
        self.assertEqual({row['target'] for row in changed},{item['target'] for item in self.c39_technical_policies()})
        for row in changed:
            self.assertFalse(row['population_policy_approved'])
            self.assertFalse(row['current_rows_verified'])
            self.assertFalse(row['application_allowed'])
            disposition=row['current_catalog_disposition_C39']
            self.assertTrue(disposition['technical_classification_only'])
            self.assertFalse(disposition['new_population_approval_granted'])
            self.assertFalse(disposition['data_reconciliation_complete'])
        self.assertFalse(current['all_target_data_migrated'])
        self.assertFalse(current['application_allowed'])
        proof=current['canonical_evidence_path_rebindings']
        self.assertEqual((proof['canonical_WEB_paths_rebound'],proof['line_bound_references_verified']),(30,38))
        self.assertEqual((proof['full_source_excerpts_preserved'],proof['same_SQL_literal_under_current_guarded_wrapper']),(36,2))
        self.assertFalse(proof['historical_evidence_records_overwritten'])


class TargetCountSql(unittest.TestCase):
    def fixture(self):
        catalogs={'web_dev':{'tables':{'empty':table('empty'),'present':table('present')}},
                  'sif_dev':{'tables':{'other':table('other')}}}
        return {'target_table_coverage':plan.target_table_inventory(catalogs,[],[])}

    def test_emits_every_target_once_with_exact_count_and_no_metadata_estimates(self):
        sql=plan.render_target_counts_sql(self.fixture(),'web_dev')
        active=[line for line in sql.splitlines() if line and not line.startswith('--')]
        self.assertEqual(active,[
            "SELECT 'web_dev.empty' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`empty`",
            'UNION ALL',
            "SELECT 'web_dev.present' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`present`;"])
        self.assertNotIn('TABLE_ROWS',sql)
        self.assertNotIn('sif_dev.other',sql)
        self.assertIn('AFTER all selected structure',sql)
        self.assertIn('Counts alone do not prove',sql)

    def test_rejects_unknown_schema_and_unsafe_schema_identifier(self):
        with self.assertRaisesRegex(plan.Stop,'TARGET_COUNT_SCHEMA_NOT_IN_INVENTORY'):
            plan.render_target_counts_sql(self.fixture(),'gestio_dev')
        for schema in ('web_dev; SELECT 1','web_dev`','web_dev.anything',None):
            with self.subTest(schema=schema),self.assertRaisesRegex(plan.Stop,'TARGET_COUNT_SCHEMA_IDENTIFIER_INVALID'):
                plan.render_target_counts_sql(self.fixture(),schema)

    def test_rejects_unsafe_or_duplicate_table_identifiers_even_outside_selected_schema(self):
        for value in ('sif_dev.bad`name','sif_dev.bad.name','sif_dev.other'):
            fixture=self.fixture();fixture['target_table_coverage']['rows'].append({'target':value})
            with self.subTest(value=value),self.assertRaises(plan.Stop):
                plan.render_target_counts_sql(fixture,'web_dev')

    def test_requires_inventory_instead_of_silently_emitting_partial_or_empty_sql(self):
        for fixture in ({},{'target_table_coverage':{'format':'WRONG','rows':[]}}):
            with self.subTest(fixture=fixture),self.assertRaisesRegex(plan.Stop,'TARGET_COUNT_TABLE_INVENTORY_REQUIRED'):
                plan.render_target_counts_sql(fixture,'web_dev')


if __name__=='__main__':unittest.main()
