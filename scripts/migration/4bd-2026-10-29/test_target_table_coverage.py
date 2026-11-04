"""Pure target-inventory/count-SQL checks; no rows, SQL or DB connections."""
from pathlib import Path
import copy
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
                            if item.get('existing_authority_recorded') is True)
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
        self.assertEqual(catalog['counts']['target_tables_expected'],301)
        self.assertEqual(catalog['counts']['coverage_known'],146)
        self.assertEqual(catalog['counts']['owner_data_review_required'],155)
        self.assertEqual(len(document['new_tables_policy']),46)
        self.assertEqual(len(annotations['rows']),170)
        current=[row for row in annotations['rows'] if 'current_catalog_disposition_C38' in row]
        self.assertEqual({row['target'] for row in current},
                         {row['target'] for row in self.existing_technical_policies()})
        self.assertEqual(annotations['current_executable_coverage'],{
            'target_tables_expected':301,'coverage_known':146,'owner_data_review_required':155})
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
