"""Compile the conditional owner R split without deriving a legacy parent.

Schema-only synthetic catalogs; no private dump, owner PHP or database.
"""
import copy
import json
from pathlib import Path
import tempfile
import unittest

import build_table_migration_plan as compiler
import nonfiscal_batch_runner as batches


HERE = Path(__file__).resolve().parent
TARGET = 'sif_dev.factura_rectificacio'
FIELDS = ['UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA',
          'MODE_RECTIFICACIO', 'MOTIU']


class ConditionalRectificationSplit(unittest.TestCase):
    def setUp(self):
        component = json.loads((HERE / 'audit_components/economic.json').read_text())
        self.row = next(r for r in component['source_rules'] if r['source'] == 'gestio.factures')
        self.rule = next(r for r in self.row['field_rules'] if r['target'] == TARGET)
        spec = json.loads((HERE / 'data_transformations.json').read_text())
        self.spec = spec
        self.transform = next(r for r in spec['one_to_many_and_cross_service_rules']
                              if r['source'] == 'gestio.factures' and r['target'] == TARGET)

    def test_owner_boundary_agrees_between_classification_and_split_contract(self):
        self.assertEqual(self.row['classification'], 'OWNER_HANDOFF')
        for contract in (self.rule, self.transform):
            self.assertEqual(contract['source_fields'], [])
            self.assertEqual(contract['target_fields'], FIELDS)
            self.assertEqual(contract['mode'], 'UC011_OWNER_REVIEW_ONLY')
            self.assertIs(contract['automatic_data_write'], False)
        self.assertEqual(set(self.rule['external_evidence_requirements']), set(FIELDS))
        self.assertEqual(self.transform['requires_external_evidence'], FIELDS)
        self.assertFalse(self.row['owner_contract_provenance']['ready_for_import'])
        self.assertEqual(self.transform['selected_owner_ref'],
                         self.row['owner_contract_provenance']['selected_ref'])
        self.assertNotIn('sif_dev', batches.ALLOWED_SCHEMAS)
        direct = [r for r in self.spec['source_table_rules'] if r['source'] == 'gestio.factures']
        self.assertEqual(len(direct), 1)
        self.assertFalse(direct[0]['automatic_data_write'])
        self.assertNotEqual(direct[0]['target'], TARGET)

    def test_compiler_keeps_four_external_fields_outside_every_legacy_column_action(self):
        row = copy.deepcopy(self.row)
        # The production source pins are checked by the existing owner profile
        # verifier. This test exercises mapping semantics without that checkout.
        row.pop('consumer_evidence')
        row['decision_evidence'] = [{'path': 'decision.md'}]
        source_sql = 'CREATE TABLE factures (' + ','.join(
            '`' + c + '` VARCHAR(80) NULL' for c in row['source_columns']) + ')'
        source = {'gestio': {'tables': {'factures': compiler.create_definition(source_sql)[1]}}}
        destination_fields = {}
        for rule in row['field_rules']:
            destination_fields.setdefault(rule['target'], set()).update(rule['target_fields'])
        catalogs = {}
        for qualified, columns in destination_fields.items():
            schema, table = qualified.split('.')
            sql = 'CREATE TABLE ' + table + ' (' + ','.join(
                '`' + c + '` VARCHAR(80) NULL' for c in sorted(columns)) + ')'
            catalogs.setdefault(schema, {'tables': {}})['tables'][table] = compiler.create_definition(sql)[1]
        with tempfile.TemporaryDirectory() as folder:
            repo = Path(folder)
            (repo / 'decision.md').write_text('Synthetic reviewed owner boundary\n')
            result = compiler.compile_plan(source, catalogs,
                                           [('economic.json', {'source_rules': [row]})], repo=repo)
        self.assertEqual(result['blocker_codes'], [])
        self.assertEqual(result['counts']['source_columns_classified'], 24)
        compiled = result['table_rules'][0]
        index = next(i for i, r in enumerate(compiled['field_rules']) if r['target'] == TARGET)
        relation = compiled['field_rules'][index]
        self.assertEqual(relation['mapping_kind'], 'EXTERNAL_OR_TECHNICAL_INPUT')
        self.assertEqual(relation['source_fields_physical'], [])
        self.assertEqual(relation['target_fields_physical'], FIELDS)
        self.assertIn(index, compiled['external_or_technical_rule_indices'])
        for column in compiled['column_dispositions'].values():
            self.assertFalse(any(action['target'] == TARGET for action in column['actions']))
        self.assertFalse(result['application_allowed'])


if __name__ == '__main__':
    unittest.main()
