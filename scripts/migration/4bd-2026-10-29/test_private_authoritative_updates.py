"""Synthetic original-priority plans: exact before images, exclusions and pins."""
import contextlib
import io
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import generate_private_commercial_delta as commercial
import nonfiscal_batch_runner as batches
import prepare_private_authoritative_updates as producer
import snapshot_conflict_resolution as conflicts
import source_authoritative_updates as authority
from test_private_delta_generators import dump


class PrivateAuthoritativeUpdates(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        self.inputs = {name: self.root / (name + '.sql') for name in conflicts.INPUT_KEYS}
        dump(self.inputs['legacy_gestio'], [
            ('inscripcions', ['ID', 'IDPAG', 'NOM', 'FACTURA_RELACIONADA'], [
                ['1', '7001', "'original'", '12'], ['2', '7001', "'absent'", '13']]),
            ('cobraments', list(batches.ADMINISTRATIVE_LEGACY_COLUMNS['cobraments']),
             [['3'] + ['0'] * 14 + ["'source-admin'"]]),
            ('params', ['ID', 'VALOR'], [['9', "'source-config'"]]),
        ])
        dump(self.inputs['web_dev'], [
            ('inscripcions', ['ID', 'IDPAG', 'NOM', 'FACTURA_RELACIONADA', 'RUNTIME_ONLY'],
             [['1', '7001', "'target'", '11', "'runtime-kept'"]]),
            ('params', ['ID', 'VALOR'], [['9', "'target-config'"]]),
        ])
        dump(self.inputs['gestio_dev'], [
            ('cobraments', list(batches.ADMINISTRATIVE_LEGACY_COLUMNS['cobraments']),
             [['3'] + ['0'] * 14 + ["'target-admin'"]])])
        for name in ('intranet_original', 'intra_dev'):
            dump(self.inputs[name], [('usuaris', ['ID', 'PASSWORD', 'ROLS'], [['7', "''", "'0'"]])])
        self.pins = self.root / 'pins.json'
        self._pin()
        for module in (conflicts, authority):
            context = patch.object(module, 'PINS', self.pins)
            context.start()
            self.addCleanup(context.stop)
        self.bundle = self.root / 'bundle'
        self.bundle.mkdir()
        self.manifest = {'format': 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1', 'batches': [],
                         'unresolved_source_vs_dest_conflicts': {
                             'web_dev.inscripcions': 1, 'web_dev.params': 1, 'gestio_dev.cobraments': 1}}
        self.manifest_path = self.bundle / 'manifest.json'
        self.manifest_path.write_text(json.dumps(self.manifest))
        self.output = self.root / 'updates'

    def _pin(self):
        self.pins.write_text(json.dumps({'sources': {
            name: {'filename': path.name, 'sha256': commercial.sha256(path)}
            for name, path in self.inputs.items()}}))

    def reconstruct(self, scope=None):
        return producer.reconstruct(self.bundle, self.inputs, scope)

    def build(self, scope=None):
        return producer.build(self.bundle, self.inputs, self.output, scope)

    def test_original_values_replace_only_material_source_fields_and_keep_identity(self):
        document = self.reconstruct()
        self.assertEqual(document, self.reconstruct())
        self.assertEqual(document['decision_id'], 'C37')
        self.assertEqual(document['source_authority'], 'ORIGINALS_NONFISCAL_FIELDS')
        self.assertEqual(len(document['rows']), 2)
        row = next(row for row in document['rows'] if row['table'] == 'inscripcions')
        self.assertEqual(row['columns'], ['ID', 'IDPAG', 'NOM', 'FACTURA_RELACIONADA'])
        self.assertEqual(row['before_values'], ['1', '7001', "'target'", '11'])
        self.assertEqual(row['after_values'], ['1', '7001', "'original'", '12'])
        self.assertEqual(row['update_columns'], ['NOM', 'FACTURA_RELACIONADA'])
        self.assertNotIn('RUNTIME_ONLY', row['columns'])
        self.assertNotIn("'absent'", str(document['rows']))
        self.assertEqual(set(document['source_paths']), conflicts.INPUT_KEYS)
        self.assertEqual(set(document['source_snapshots']), conflicts.INPUT_KEYS)

    def test_private_outputs_have_exact_hashes_no_public_values_and_leave_bundle_intact(self):
        before = self.manifest_path.read_bytes()
        summary = self.build()
        self.assertEqual(summary['status'], 'PREPARED_NOT_APPLIED')
        self.assertEqual((summary['scoped_update_rows'], summary['global_initial_conflict_rows'],
                          summary['outside_scope_initial_conflict_rows']), (2, 3, 1))
        self.assertEqual(summary['approved_changed_fields'], 3)
        plan = self.output / producer.PLAN_FILE
        self.assertEqual(summary['files_sha256'][plan.name], commercial.sha256(plan))
        self.assertEqual(summary['files_bytes'][plan.name], plan.stat().st_size)
        self.assertEqual(self.manifest_path.read_bytes(), before)
        self.assertEqual(self.output.stat().st_mode & 0o777, 0o700)
        self.assertTrue(all(path.stat().st_mode & 0o777 == 0o600 for path in self.output.iterdir()))
        text = (self.output / 'summary.json').read_text()
        self.assertNotIn('source_paths', text)
        self.assertNotIn('original', text)
        self.assertNotIn('target-admin', text)
        self.assertFalse(summary['application_performed'])
        self.assertTrue(summary['no_connections_made'])

    def test_subset_does_not_edit_or_reduce_original_global_conflict_index(self):
        document = self.reconstruct(['web_dev.inscripcions'])
        self.assertEqual({row['table'] for row in document['rows']}, {'inscripcions'})
        summary = self.build(['web_dev.inscripcions'])
        self.assertEqual(summary['outside_scope_initial_conflict_rows'], 2)
        self.assertEqual(sum(self.manifest['unresolved_source_vs_dest_conflicts'].values()), 3)

    def test_out_of_scope_and_duplicate_selection_are_rejected_without_output(self):
        for scope in (['gestio_dev.factures'], ['web_dev.params'], ['intra_dev.usuaris'],
                      ['sif_dev.factura'], ['gestio_dev.intranet'],
                      ['web_dev.inscripcions', 'web_dev.inscripcions']):
            with self.subTest(scope=scope), self.assertRaises(producer.Stop):
                self.build(scope)
        self.assertFalse(self.output.exists())

    def test_changed_idpag_requires_review_instead_of_source_overwrite(self):
        path = self.inputs['web_dev']
        path.write_text(path.read_text().replace('7001', '7009'))
        self._pin()
        with self.assertRaisesRegex(producer.Stop, 'PROTECTED'):
            self.build()
        self.assertFalse(self.output.exists())

    def test_primary_key_mutation_cannot_become_an_update(self):
        original = producer.dossier._target_rows
        def different_key(*args, **kwargs):
            rows = original(*args, **kwargs)
            next(iter(rows['web_dev.inscripcions'].values()))['ID'] = '999'
            return rows
        with patch.object(producer.dossier, '_target_rows', side_effect=different_key):
            with self.assertRaisesRegex(producer.Stop, 'PROTECTED'):
                self.build()
        self.assertFalse(self.output.exists())

    def test_password_and_acl_changes_are_never_prepared(self):
        for column in ('PASSWORD', 'ROLS', 'PERMISSION', 'VALOR'):
            with self.subTest(column=column):
                for name, value in (('legacy_gestio', "'source-protected'"),
                                    ('web_dev', "'target-protected'")):
                    dump(self.inputs[name], [('inscripcions', ['ID', 'IDPAG', column], [['1', '7001', value]])])
                dump(self.inputs['gestio_dev'], [('cobraments', ['ID', 'NOM'], [['3', "'source-admin'"]])])
                self.manifest['unresolved_source_vs_dest_conflicts'] = {'web_dev.inscripcions': 1}
                self.manifest_path.write_text(json.dumps(self.manifest))
                self._pin()
                with self.assertRaisesRegex(producer.Stop, 'PROTECTED'):
                    self.build()
                self.assertFalse(self.output.exists())

    def test_missing_target_column_is_structure_review_not_implicit_update(self):
        path = self.inputs['web_dev']
        dump(path, [('inscripcions', ['ID', 'IDPAG', 'NOM'], [['1', '7001', "'target'"]]),
                    ('params', ['ID', 'VALOR'], [['9', "'target-config'"]])])
        self._pin()
        with self.assertRaisesRegex(producer.Stop, 'COLUMN_ABSENT'):
            self.build()
        self.assertFalse(self.output.exists())

    def test_approved_temporal_and_integer_equivalences_keep_target_literals(self):
        for name, phone, stamp, phone_type in (
                ('legacy_gestio', '123', "'2026-01-02 12:34:56.000000'", 'int'),
                ('web_dev', "'123'", "'2026-01-02 12:34:56'", 'varchar(40)')):
            dump(self.inputs[name], [('inscripcions', ['ID', 'IDPAG', 'NOM', 'PHONE', 'STAMP'],
                                     [['1', '7001', "'source'" if name == 'legacy_gestio' else "'target'",
                                       phone, stamp]])])
            path = self.inputs[name]
            path.write_text('CREATE TABLE `inscripcions` (\n `ID` int,\n `IDPAG` bigint,\n'
                            ' `NOM` varchar(40),\n `PHONE` ' + phone_type + ',\n'
                            ' `STAMP` datetime(6)\n);\n' + path.read_text())
        dump(self.inputs['gestio_dev'], [('cobraments', ['ID', 'NOM'], [['3', "'source-admin'"]])])
        self.manifest['unresolved_source_vs_dest_conflicts'] = {'web_dev.inscripcions': 1}
        self.manifest_path.write_text(json.dumps(self.manifest))
        self._pin()
        row = self.reconstruct()['rows'][0]
        self.assertEqual(row['update_columns'], ['NOM'])
        self.assertEqual(row['after_values'][-2:], ["'123'", "'2026-01-02 12:34:56'"])

    def test_changed_source_or_immutable_index_cannot_publish_a_plan(self):
        self.inputs['legacy_gestio'].write_text('-- replaced original\n')
        with self.assertRaisesRegex(conflicts.Stop, 'PINNED_INPUT_CHANGED'):
            self.build()
        self.assertFalse(self.output.exists())

    def test_input_mutation_during_target_scan_is_detected_before_publication(self):
        original = producer.dossier._target_rows
        def mutate(*args, **kwargs):
            rows = original(*args, **kwargs)
            self.inputs['web_dev'].write_text(self.inputs['web_dev'].read_text() + '-- changed\n')
            return rows
        with patch.object(producer.dossier, '_target_rows', side_effect=mutate):
            with self.assertRaisesRegex(producer.Stop, 'PINNED_INPUT_CHANGED'):
                self.build()
        self.assertFalse(self.output.exists())

    def test_outputs_cannot_overwrite_or_use_checkout_or_symlink(self):
        self.build()
        with self.assertRaisesRegex(producer.Stop, 'ALREADY_EXISTS'):
            self.build()
        with self.assertRaises(ValueError):
            producer.build(self.bundle, self.inputs, conflicts.HERE / 'private-updates-must-not-exist')
        link = self.root / 'output-link'
        link.symlink_to(self.output, target_is_directory=True)
        with self.assertRaisesRegex(producer.Stop, 'SYMLINK'):
            producer.build(self.bundle, self.inputs, link)

    def test_cli_failure_does_not_print_private_exception_details(self):
        with patch.object(sys, 'argv', ['producer', '--source-dir', str(self.root),
                                       '--bundle', str(self.bundle), '--out-private', str(self.output)]), \
                patch.object(producer, 'build', side_effect=RuntimeError('PERSONAL-SECRET')), \
                contextlib.redirect_stdout(io.StringIO()) as captured:
            self.assertEqual(producer.main(), 2)
        self.assertNotIn('PERSONAL-SECRET', captured.getvalue())
        self.assertIn('BLOCKED_REVIEW_INPUTS', captured.getvalue())


if __name__ == '__main__':
    unittest.main()
