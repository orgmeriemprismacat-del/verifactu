"""Explicit C43 source review preserves first90 and grants no activation authority."""
import copy
import hashlib
import json
from pathlib import Path
import socket
import sys
import tempfile
import unittest
from unittest.mock import patch

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE / 'sif_dev'))
import prepare_execution_effect_matrix as matrix


class C43ExecutionEffectReview(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.delta = json.loads(matrix.C43_NOTES.read_text())
        cls.parent = matrix.expand_c41_notes(matrix.load_c41_parent(matrix.REPO),
                                            json.loads(matrix.C41_NOTES.read_text()))
        cls.historical = json.loads((matrix.REPO / matrix.C23_MATRIX_REL).read_text())
        with patch.object(socket, 'create_connection', side_effect=AssertionError('offline only')):
            cls.report = matrix.compose(matrix.REPO, review_profile=matrix.C43_REVIEW_PROFILE)

    def test_explicit149_sources91_pending_and_no_execution_authority(self):
        self.assertEqual(matrix.DEFAULT_REVIEW_PROFILE, 'current90-c41')
        self.assertEqual(self.report['routing_review']['profile'], 'current91-c43')
        self.assertEqual(self.report['all_canonical_source_files_checked'], 149)
        self.assertEqual(self.report['canonical_files'], 91)
        self.assertEqual(self.report['snapshot_ledger_rows'], 58)
        self.assertEqual(self.report['summary']['files_with_domain_review_routing'], 86)
        self.assertEqual(self.report['summary']['files_with_technical_shared_review_routing'], 5)
        self.assertEqual(self.report['summary']['functional_effect_approvals_granted'], 0)
        for flag in ('application_allowed', 'ledger_adoption_allowed', 'semantic_effects_approved',
                     'actual_database_ledger_revalidated', 'full_package_certified_complete'):
            self.assertFalse(self.report[flag])

    def test_first90_classifications_source_effects_and_routes_are_preserved(self):
        self.assertEqual(self.report['first90_summary'], self.historical['summary'])
        self.assertEqual(len(self.report['files'][:90]), 90)
        for old, current in zip(self.historical['files'], self.report['files'][:90]):
            for key in ('step', 'migration_file', 'canonical_full_file',
                        'effects_from_existing_inventory', 'routing_classification',
                        'application_allowed', 'ledger_adoption_allowed', 'semantic_effects_approved'):
                self.assertEqual(old[key], current[key], (old['migration_file'], key))
            clean = lambda rows: [{k: v for k, v in item.items() if k != 'evidence'} for item in rows]
            for key in ('review_owner_routing', 'technical_shared_review_routing'):
                self.assertEqual(clean(old[key]), clean(current[key]))
        self.assertEqual(self.delta['classification_inherited'], self.parent['c23_review']['classification'])

    def test_new149_is_empty_additive_source_with_exact_two_triggers(self):
        row = self.report['files'][90]
        self.assertEqual(row['migration_file'], matrix.COEXISTENCE_HOLD_EXTENSION)
        self.assertEqual(row['routing_classification'], 'TECHNICAL_SHARED')
        effects = row['effects_from_existing_inventory']
        self.assertEqual(effects['persistent_data_write_targets'], [])
        self.assertEqual(effects['drop_operations'], 0)
        self.assertFalse(effects['dynamic_ddl'])
        self.assertEqual(effects['trigger_definitions'],
            ['trg_fiscal_sequence_coexistence_insert', 'trg_fiscal_sequence_coexistence_update'])
        self.assertEqual([x['table'] for x in effects['direct_structure_objects']],
                         ['historical_invoice_coexistence_hold'])
        self.assertFalse(effects['metadata_dependent_structure_change']['hold_activated_by_DDL'])
        self.assertFalse(row['application_allowed'])
        self.assertFalse(self.delta['extension']['automatic_activation'])
        self.assertEqual(self.delta['extension']['seed_rows'], 0)

    def test_historical_prefix90_and_narrow149_method_are_distinct(self):
        historical = self.report['bounded_recovery_mode']
        self.assertEqual(historical['maximum_supported_initial_prefix'], 90)
        self.assertFalse(historical['all_pending_files_supported'])
        stage = self.report['additive_coexistence_hold_stage']
        self.assertEqual(stage['requires_exact_registered_predecessor_count'], 148)
        self.assertEqual(stage['canonical_runner_method'],
                         'MigrationRunner::migrateHistoricalCoexistenceHoldMigration')
        self.assertFalse(stage['seeds_executed'])
        self.assertFalse(stage['hold_activated_by_DDL'])
        self.assertFalse(stage['current_target_qualified'])

    def test_closed_c43_delta_rejects_scope_route_authority_or_binding_changes(self):
        mutations = [
            lambda x: x['authority'].update(hold_row_activated=True),
            lambda x: x['authority'].update(historical_import_approved_by_inventory=True),
            lambda x: x['authority'].update(application_allowed=True),
            lambda x: x['extension'].update(seed_rows=1),
            lambda x: x['extension'].update(automatic_activation=True),
            lambda x: x['classification_inherited'].update(domain_review_routed_files=87),
            lambda x: x['technical_shared_route'].update(functional_approval_granted=True),
            lambda x: x['technical_shared_route']['migration_files'].append('unknown.sql'),
            lambda x: x['reviewed_parent_notes'].update(sha256='0' * 64),
            lambda x: x['preserved_current90_plan'].update(sha256='0' * 64),
            lambda x: x['reviewed_canonical_source_inventory'].update(files=150),
            lambda x: x['reviewed_source_updates'].pop(next(iter(x['reviewed_source_updates']))),
            lambda x: x['evidence'].pop('c43_sequence_consumer'),
        ]
        for number, mutate in enumerate(mutations):
            changed = copy.deepcopy(self.delta)
            mutate(changed)
            with self.subTest(mutation=number), self.assertRaises(matrix.Stop):
                matrix.expand_c43_notes(self.parent, changed)

    def test_current_bindings_are_exact_and_previous_references_are_retained(self):
        inventory = matrix.c22_reference_inventory(self.parent)
        self.assertEqual(set(self.delta['reviewed_source_updates']), set(matrix.C43_SOURCE_UPDATE_RANGES))
        for key, update in self.delta['reviewed_source_updates'].items():
            self.assertEqual(update['previous_reference'], inventory[key])
            self.assertEqual(update['previous_source_sha256'], inventory[key]['expected_source_sha256'])
            matrix.evidence(matrix.REPO, update['current_reference'])
        for ref in self.delta['evidence'].values():
            matrix.evidence(matrix.REPO, ref)
        self.assertEqual(hashlib.sha256(matrix.C41_NOTES.read_bytes()).hexdigest(), matrix.C41_NOTES_SHA256)

    def test_tampered149_source_is_rejected_before_effect_review(self):
        row = json.loads((matrix.REPO / matrix.STRUCTURE_REL / matrix.C43_CURRENT_PLAN).read_text())['files'][90]
        snapshot = json.loads((matrix.REPO / matrix.STRUCTURE_REL / 'snapshot_structure.json').read_text())
        with tempfile.TemporaryDirectory(prefix='prisma-c43-source-') as tmp:
            root = Path(tmp)
            target = root / row['canonical_path']
            target.parent.mkdir(parents=True)
            target.write_bytes((matrix.REPO / row['canonical_path']).read_bytes() + b'\n-- drift\n')
            with self.assertRaisesRegex(matrix.Stop, 'CANONICAL_SOURCE_CHANGED'):
                matrix.reviewed_coexistence_hold_extension(matrix.exporter(matrix.REPO), row, snapshot, root)

    def test_new_technical_source_is_not_exported_as_an_alternative_SQL(self):
        row = json.loads((matrix.REPO / matrix.STRUCTURE_REL / matrix.C43_CURRENT_PLAN).read_text())['files'][90]
        snapshot = json.loads((matrix.REPO / matrix.STRUCTURE_REL / 'snapshot_structure.json').read_text())
        result = matrix.reviewed_coexistence_hold_extension(matrix.exporter(matrix.REPO), row, snapshot, matrix.REPO)
        self.assertIsNone(result['exported_sql'])
        self.assertIsNone(result['exported_sql_sha256'])
        self.assertFalse(result['application_allowed'])
        self.assertIn('LOCK TABLES', matrix.markdown(self.report))

    def test_unreviewed_future_filename_cannot_be_selected_as_hold149(self):
        row = json.loads((matrix.REPO / matrix.STRUCTURE_REL / matrix.C43_CURRENT_PLAN).read_text())['files'][90]
        snapshot = json.loads((matrix.REPO / matrix.STRUCTURE_REL / 'snapshot_structure.json').read_text())
        for key, value in [('migration_file', 'future.sql'), ('step', 92),
                           ('canonical_path', 'some-copy.sql'), ('sha256', '0' * 64)]:
            changed = {**row, key: value}
            with self.subTest(field=key), self.assertRaisesRegex(matrix.Stop, 'UNREVIEWED_C43'):
                matrix.reviewed_coexistence_hold_extension(matrix.exporter(matrix.REPO), changed, snapshot, matrix.REPO)


if __name__ == '__main__':
    unittest.main()
