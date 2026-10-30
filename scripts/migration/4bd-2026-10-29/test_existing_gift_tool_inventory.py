"""Owner-tool inventory must never widen the nonfiscal historical writer."""
from pathlib import Path
import copy
import hashlib
import json
import tempfile
import unittest

import build_table_migration_plan as planner
import generate_private_commercial_delta as commercial
import nonfiscal_batch_runner as batches

HERE=Path(__file__).resolve().parent
REPO=HERE.parents[2]
CONTRACT='UC018-EXISTING-HISTORICAL-GIFT-TOOL-REVIEW-V1'
TARGETS={'sif_dev.commercial_operation','sif_dev.commercial_entitlement','sif_dev.commercial_entitlement_event'}


class ExistingGiftToolInventory(unittest.TestCase):
    def setUp(self):
        self.data=json.loads((HERE/'data_transformations.json').read_text())
        self.component=json.loads((HERE/'audit_components/academic.json').read_text())
        self.gift=next(r for r in self.component['source_rules']if r['source']=='gestio.regal')
        self.contract=next(c for c in self.data['existing_owner_tool_review_contracts']if c['id']==CONTRACT)

    def compile(self,component=None):
        component=copy.deepcopy(component or self.component)
        component['source_rules']=[copy.deepcopy(self.gift)]
        component['new_tables_policy']=[p for p in component['new_tables_policy']if p['target']in TARGETS]
        cols=self.gift['field_rules'][0]['source_fields']
        ddl='CREATE TABLE regal ('+','.join('`'+c+'` '+('INT NOT NULL'if c=='ID'else'VARCHAR(200) NULL')for c in cols)+',PRIMARY KEY (`ID`))'
        original=planner.create_definition(ddl)[1]
        source={'gestio':{'tables':{'regal':original}}}
        target={'web_dev':{'tables':{'regal':copy.deepcopy(original)}},'sif_dev':{'tables':{}}}
        for name in TARGETS:
            table=name.split('.',1)[1]
            target['sif_dev']['tables'][table]=planner.create_definition('CREATE TABLE '+table+' (`ID` INT NOT NULL,PRIMARY KEY (`ID`))')[1]
        return planner.compile_plan(source,target,[('academic.json',component)],repo=REPO)

    def test_catalog_compilation_keeps_only_original_web_copy(self):
        result=self.compile()
        self.assertEqual(result['blocker_codes'],[])
        self.assertEqual(result['counts']['source_tables_classified'],1)
        self.assertEqual(result['counts']['source_columns_classified'],21)
        row=result['table_rules'][0]
        self.assertEqual(row['classification'],'COPY')
        self.assertEqual(row['targets'],['web_dev.regal'])
        self.assertEqual(row['field_rules'][0]['source_fields'],row['field_rules'][0]['target_fields'])
        self.assertEqual({p['target']for p in result['new_tables_policy']},TARGETS)
        for policy in result['new_tables_policy']:
            self.assertEqual(policy['history_policy'],'EXISTING_OWNER_TOOL_REVIEW_ONLY')
            self.assertIs(policy['automatic_data_write'],False)
            self.assertEqual(policy['execution_authority'],'NOT_ESTABLISHED_FOR_THIS_MIGRATION')
        self.assertIs(result['application_allowed'],False)

    def test_cross_service_contract_does_not_authorize_side_effects(self):
        direct=next(r for r in self.data['source_table_rules']if r['source']=='gestio.regal')
        self.assertEqual(direct['target'],'web_dev.regal')
        self.assertEqual(direct['policy'],'PRESERVE_PK_INSERT_MISSING_ONLY')
        self.assertIs(direct['automatic_data_write'],True)
        owner=[r for r in self.data['one_to_many_and_cross_service_rules']if r['source']=='gestio.regal']
        self.assertEqual({r['target']for r in owner},TARGETS)
        self.assertTrue(all(r['mode']=='EXISTING_OWNER_TOOL_REVIEW_ONLY'and r['automatic_data_write']is False for r in owner))
        self.assertIs(self.contract['functional_or_fiscal_approval_granted'],False)
        self.assertIs(self.contract['historical_eligibility_inferred'],False)
        self.assertIs(self.contract['no_service_cli_or_writer_invoked'],True)
        self.assertEqual(set(self.contract['writes_sif_tables']),{t.split('.',1)[1]for t in TARGETS})
        effects=' '.join(self.contract['side_effects'])
        for effect in ['PAID','BILLABLE','EXEMPT','0.00','ACTIVE','ISSUED_AT','UPDATE']:
            self.assertIn(effect,effects)
        self.assertIs(self.contract['tools']['per_gift_processor']['explicit_execute_or_review_confirmation_flag'],False)

    def test_nonfiscal_writer_still_rejects_owner_targets_before_connection(self):
        mapping=batches.key_map(HERE)
        self.assertNotIn('sif_dev',mapping)
        with tempfile.TemporaryDirectory()as folder:
            sql=Path(folder)/'not-authorized.sql'
            sql.write_text('USE `sif_dev`;\n'+commercial.sql_insert('commercial_entitlement',{'ID':'1'},['ID']))
            with self.assertRaisesRegex(batches.Stop,'TARGET_SCHEMA_UNVERIFIED'):
                list(batches.source_records(sql,mapping))
            sql.write_text('USE `web_dev`;\n'+commercial.sql_insert('commercial_entitlement',{'ID':'1'},['ID']))
            with self.assertRaises(batches.Stop):
                list(batches.source_records(sql,mapping))

    def test_changed_owner_code_forces_inventory_review(self):
        for path,expected in self.component['consumer_code_sha256'].items():
            self.assertEqual(hashlib.sha256((REPO/path).read_bytes()).hexdigest(),expected)
        drift=copy.deepcopy(self.component)
        path='sif/src/Service/GiftEntitlementIssuerService.php'
        drift['consumer_code_sha256'][path]='0'*64
        self.assertIn('DECLARED_CONSUMER_EVIDENCE_SHA_CHANGED:'+path,self.compile(drift)['blocker_codes'])


if __name__=='__main__':unittest.main()
