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
