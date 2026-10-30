#!/usr/bin/env python3
"""Full-source copy postflight, synthetic dumps only and no database."""
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import reconcile_current_copy_targets as postflight
import generate_private_commercial_delta as commercial
import nonfiscal_batch_runner as batches
from test_private_delta_generators import dump as fragment_dump


def dump(path, rows, types=None):
    """A full copy-projection export; fragment-only fixtures remain elsewhere."""
    ownership = json.loads(postflight.PK_MAP.read_text())['target_primary_keys']
    if path.name in ('legacy_gestio.sql', 'current_web_dev.sql'):
        tables = dict(ownership['web_dev'])
        if path.name == 'legacy_gestio.sql':
            tables.update(ownership['gestio_dev'])
        tables = {name: list(columns) for name, columns in tables.items()
                  if name not in commercial.LEGACY_OUT_OF_SCOPE}
        tables['inscripcions'] = ['ID', 'IDPAG', 'NOM']
    elif path.name == 'current_gestio_dev.sql':
        tables = {name: list(columns) for name, columns in ownership['gestio_dev'].items()
                  if name not in commercial.LEGACY_OUT_OF_SCOPE}
    else:
        tables = {name: ['ID'] for name in postflight.intra.ALL}
        tables.update(usuaris=['ID', 'PASSWORD', 'ROLS'], params=['ID', 'VALOR'])
    for name, columns, _ in rows:
        tables[name] = columns
    fragment_dump(path, rows)
    ddl = ''.join('CREATE TABLE `' + table + '` (\n' +
                  ',\n'.join('  `' + column + '` ' + (types or {}).get((table,column),'varchar(200)') +
                             ' NULL' for column in columns) +
                  '\n);\n' for table, columns in sorted(tables.items()))
    path.write_text(ddl + path.read_text())


class CurrentCopyPostflight(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.originals = {k: self.root / (k + '.sql') for k in postflight.ORIGINALS}
        self.targets = {k: self.root / ('current_' + k + '.sql') for k in postflight.TARGETS}
        dump(self.originals['legacy_gestio'], [
            ('inscripcions', ['ID', 'IDPAG', 'NOM'], [['1', '7001', "'fixture'"]]),
            ('params', ['ID', 'VALOR'], [['3', "'production-config'"]]),
            ('factures', ['id', 'num'], [['4', "'historical-reference'"]]),
            ('intranet', ['ID', 'PASSWORD'], [['5', "'retired-secret'"]])])
        dump(self.targets['web_dev'], [
            ('inscripcions', ['ID', 'IDPAG', 'NOM'], [['1', '7001', "'fixture'"]]),
            ('params', ['ID', 'VALOR'], [['3', "'development-config'"]])])
        dump(self.targets['gestio_dev'], [])
        dump(self.originals['intranet_original'], [
            ('usuaris', ['ID', 'PASSWORD', 'ROLS'], [['7', "'production-password'", "'0,42'"]]),
            ('params', ['ID', 'VALOR'], [['9', "'production-url-or-key'"]])])
        dump(self.targets['intra_dev'], [
            ('usuaris', ['ID', 'PASSWORD', 'ROLS'], [['7', "''", "'0,42'"]]),
            ('params', ['ID', 'VALOR'], [['9', "''"]])])
        pins = self.root / 'pins.json'
        pins.write_text(json.dumps({'sources': {k: {'sha256': commercial.sha256(p)}
                                              for k, p in self.originals.items()}}))
        self.patch = patch.object(postflight, 'PINS', pins)
        self.patch.start()
        self.addCleanup(self.patch.stop)

    def reconcile(self, name='result', hashes=None):
        expected = hashes or {k: commercial.sha256(p) for k, p in self.targets.items()}
        return postflight.reconcile(self.originals, self.targets, expected, self.root / name)

    def test_complete_copy_projections_keep_exclusions_and_inert_values(self):
        with patch.object(batches, 'process', side_effect=AssertionError('No executor in offline postflight')):
            report = self.reconcile()
        self.assertTrue(report['all_copied_rows_reconciled'])
        self.assertEqual(report['totals']['source_rows'], 3)
        self.assertEqual(report['totals']['matching_rows'], 3)
        self.assertEqual(report['totals']['missing_rows'], 0)
        self.assertNotIn('gestio_dev.intranet', report['by_table'])
        self.assertNotIn('gestio_dev.factures', report['by_table'])
        self.assertNotIn('web_dev.params', report['by_table'])
        self.assertFalse(report['rbac_permissions_reviewed'])
        self.assertFalse(report['fiscal_import_authorized'])
        self.assertFalse(report['historical_reconciliation_complete'])
        self.assertFalse(report['target_server_identity_verified'])
        self.assertFalse(report['ready_for_cutover'])
        self.assertTrue(report['no_connections_made'])
        self.assertEqual(sorted(p.name for p in (self.root/'result/intra_diagnostic').glob('*.sql')),
                         ['01_legacy_business_missing.sql', '02_users_inert.sql', '03_params_disabled.sql'])

    def test_changed_already_present_row_is_found_without_missing_batch_rows(self):
        dump(self.targets['web_dev'], [
            ('inscripcions', ['ID', 'IDPAG', 'NOM'], [['1', '7001', "'edited-after-preparation'"]])])
        report = self.reconcile()
        self.assertFalse(report['all_copied_rows_reconciled'])
        self.assertEqual(report['totals']['missing_rows'], 0)
        self.assertEqual(report['totals']['divergent_rows'], 1)
        delta = json.loads((self.root/'result/commercial_diagnostic/delta_report.json').read_text())
        self.assertEqual(delta['files_created'], 0)
        self.assertTrue(report['includes_rows_outside_prepared_batches'])

    def test_equivalent_temporal_preexisting_rows_reconcile_without_missing_batches(self):
        commercial_types = {('inscripcions','AT'): 'datetime(6)'}
        dump(self.originals['legacy_gestio'], [('inscripcions', ['ID','IDPAG','AT'],
            [['1','7001',"'2026-01-02 12:34:56.000000'"]])], commercial_types)
        dump(self.targets['web_dev'], [('inscripcions', ['ID','IDPAG','AT'],
            [['1','7001',"'2026-01-02 12:34:56'"]])], commercial_types)
        intra_types = {('usuaris','AT'): 'timestamp(3)', ('params','AT'): 'datetime(6)'}
        dump(self.originals['intranet_original'], [
            ('usuaris',['ID','PASSWORD','ROLS','AT'],
             [['7',"'production-password'","'0,42'","'2026-01-02 12:34:56.123000'"]]),
            ('params',['ID','VALOR','AT'], [['9',"'production-config'","'0000-00-00 00:00:00'"]])], intra_types)
        dump(self.targets['intra_dev'], [
            ('usuaris',['ID','PASSWORD','ROLS','AT'],
             [['7',"''","'0,42'","'2026-01-02 12:34:56.123'"]]),
            ('params',['ID','VALOR','AT'], [['9',"''","'0000-00-00 00:00:00.000000'"]])], intra_types)
        # Pin the actual synthetic original bytes, rather than bypassing input
        # integrity. Both generators and the full-source postflight run normally.
        postflight.PINS.write_text(json.dumps({'sources': {key:{'sha256':commercial.sha256(path)}
                                                          for key,path in self.originals.items()}}))
        before = {key:commercial.sha256(path) for key,path in {**self.originals,**self.targets}.items()}
        report = self.reconcile()
        self.assertTrue(report['all_copied_rows_reconciled'])
        self.assertEqual(report['totals']['matching_rows'], 3)
        self.assertEqual(report['totals']['missing_rows'], 0)
        self.assertEqual(report['totals']['divergent_rows'], 0)
        self.assertEqual(before, {key:commercial.sha256(path)
                                 for key,path in {**self.originals,**self.targets}.items()})
        diagnostic = json.loads((self.root/'result/commercial_diagnostic/delta_report.json').read_text())
        self.assertEqual(diagnostic['rows_same_after_integer_to_text_projection_by_table'], {})
        self.assertEqual(diagnostic['files_created'], 0)
        self.assertFalse(report['application_allowed'])

    def test_real_temporal_difference_in_preexisting_row_still_requires_review(self):
        dtype = {('inscripcions','AT'): 'datetime(6)'}
        dump(self.originals['legacy_gestio'], [('inscripcions',['ID','IDPAG','AT'],
            [['1','7001',"'2026-01-02 12:34:56.000001'"]])], dtype)
        dump(self.targets['web_dev'], [('inscripcions',['ID','IDPAG','AT'],
            [['1','7001',"'2026-01-02 12:34:56.000000'"]])], dtype)
        pins = json.loads(postflight.PINS.read_text())
        pins['sources']['legacy_gestio']['sha256'] = commercial.sha256(self.originals['legacy_gestio'])
        postflight.PINS.write_text(json.dumps(pins))
        report = self.reconcile()
        self.assertFalse(report['all_copied_rows_reconciled'])
        self.assertEqual(report['totals']['missing_rows'], 0)
        self.assertEqual(report['totals']['divergent_rows'], 1)

    def test_missing_source_column_blocks_incomplete_projection_before_output(self):
        dump(self.targets['web_dev'], [('inscripcions', ['ID', 'IDPAG'], [['1', '7001']])])
        with self.assertRaisesRegex(commercial.Stop, 'DDL_COVERAGE_INCOMPLETE'):
            self.reconcile()
        self.assertFalse((self.root/'result').exists())

    def test_matching_insert_does_not_hide_undeclared_physical_column(self):
        path = self.targets['web_dev']
        text = path.read_text()
        start = text.index('CREATE TABLE `inscripcions` (')
        end = text.index(');', start) + 2
        path.write_text(text[:start] + 'CREATE TABLE `inscripcions` (\n  `ID` int\n);' + text[end:])
        with self.assertRaisesRegex(commercial.Stop, 'DDL_COVERAGE_INCOMPLETE'):
            self.reconcile()
        self.assertFalse((self.root/'result').exists())

    def test_empty_copy_table_without_ddl_is_not_a_reconciled_zero(self):
        path = self.targets['web_dev']
        text = path.read_text()
        start = text.index('CREATE TABLE `packs` (')
        end = text.index(');', start) + 2
        path.write_text(text[:start] + text[end:])
        with self.assertRaisesRegex(commercial.Stop, 'DDL_COVERAGE_INCOMPLETE'):
            self.reconcile()
        self.assertFalse((self.root/'result').exists())

    def test_original_insert_must_cover_all_declared_source_fields(self):
        path = self.originals['legacy_gestio']
        text = path.read_text().replace('INSERT INTO `inscripcions` (`ID`, `IDPAG`, `NOM`) VALUES\n'
                                        "(1, 7001, 'fixture');", 'INSERT INTO `inscripcions` (`ID`) VALUES\n(1);')
        self.assertNotEqual(text, path.read_text())
        path.write_text(text)
        pins = json.loads(postflight.PINS.read_text())
        pins['sources']['legacy_gestio']['sha256'] = commercial.sha256(path)
        postflight.PINS.write_text(json.dumps(pins))
        with self.assertRaisesRegex(commercial.Stop, 'INSERT_COLUMN_COVERAGE_INCOMPLETE'):
            self.reconcile()
        self.assertFalse((self.root/'result').exists())

    def test_missing_and_target_only_rows_are_counted_without_deleting(self):
        dump(self.targets['web_dev'], [('inscripcions', ['ID', 'IDPAG', 'NOM'], [['2', '8001', "'target-only'"]])])
        before = self.targets['web_dev'].read_bytes()
        report = self.reconcile()
        self.assertEqual(report['totals']['missing_rows'], 1)
        self.assertEqual(report['totals']['target_only_rows'], 1)
        self.assertFalse(report['application_allowed'])
        self.assertTrue(report['generated_deltas_are_diagnostics_not_execution_authority'])
        self.assertEqual(self.targets['web_dev'].read_bytes(), before)

    def test_wrong_current_target_hash_blocks_before_creating_output(self):
        expected = {k: commercial.sha256(p) for k, p in self.targets.items()}
        expected['web_dev'] = '0'*64
        with self.assertRaisesRegex(postflight.Stop, 'INPUT_SHA_MISMATCH:web_dev'):
            self.reconcile(hashes=expected)
        self.assertFalse((self.root/'result').exists())

    def test_target_only_rows_do_not_invalidate_source_match_but_require_owner_review(self):
        dump(self.targets['web_dev'], [('inscripcions', ['ID', 'IDPAG', 'NOM'], [
            ['1', '7001', "'fixture'"], ['2', '8001', "'new-target-row'"]])])
        report = self.reconcile()
        self.assertTrue(report['all_copied_rows_reconciled'])
        self.assertTrue(report['review_required'])
        self.assertEqual(report['totals']['target_only_rows'], 1)
        self.assertFalse(report['application_allowed'])

    def test_changed_original_pin_is_not_silently_adopted(self):
        with self.originals['legacy_gestio'].open('a') as output:
            output.write('-- changed original\n')
        with self.assertRaisesRegex(postflight.Stop, 'INPUT_SHA_MISMATCH:legacy_gestio'):
            self.reconcile()
        self.assertFalse((self.root/'result').exists())

    def test_target_changed_during_comparison_has_no_final_report(self):
        original = commercial.build
        def compare_then_change(*args, **kwargs):
            result = original(*args, **kwargs)
            with self.targets['web_dev'].open('a') as output:
                output.write('-- new snapshot arrived during comparison\n')
            return result
        with patch.object(commercial, 'build', side_effect=compare_then_change):
            with self.assertRaisesRegex(postflight.Stop, 'INPUT_CHANGED_DURING_RUN'):
                self.reconcile()
        self.assertFalse((self.root/'result/copy_reconciliation.json').exists())


if __name__ == '__main__':
    unittest.main()
