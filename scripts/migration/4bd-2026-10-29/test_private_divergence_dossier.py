"""Private, synthetic initial differences; no connection or SQL execution."""
import hashlib
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import generate_private_commercial_delta as commercial
import prepare_private_divergence_dossier as dossier
import snapshot_conflict_resolution as conflicts
from test_private_delta_generators import dump


class Dossier(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.inputs = {key: self.root / (key + '.sql') for key in conflicts.INPUT_KEYS}
        dump(self.inputs['legacy_gestio'], [
            ('inscripcions', ['ID', 'NOM', 'PASSWORD'], [['1', "'original-name'", "'source-password'"]]),
            ('estat', ['ID', 'NOM'], [['3', "'source-admin'"]]),
            ('params', ['ID', 'VALOR'], [['9', "'source-config-secret'"]]),
        ])
        dump(self.inputs['web_dev'], [
            ('inscripcions', ['ID', 'NOM', 'PASSWORD'], [['1', "'target-name'", "'target-password'"]]),
            ('params', ['ID', 'VALOR'], [['9', "'target-config-secret'"]]),
        ])
        dump(self.inputs['gestio_dev'], [('estat', ['ID', 'NOM'], [['3', "'target-admin'"]])])
        dump(self.inputs['intranet_original'], [
            ('usuaris', ['ID', 'PASSWORD', 'ROLS'], [['7', "'reversible-source-password'", "'0'"]]),
            ('params', ['ID', 'VALOR'], [['8', "'intra-source-config'"]]),
        ])
        dump(self.inputs['intra_dev'], [
            ('usuaris', ['ID', 'PASSWORD', 'ROLS'], [['7', "'intra-target-password'", "'42'"]]),
            ('params', ['ID', 'VALOR'], [['8', "'intra-target-config'"]]),
        ])
        self.pins = self.root / 'pins.json'
        self._pin()
        self.pin_patch = patch.object(conflicts, 'PINS', self.pins)
        self.pin_patch.start()
        self.addCleanup(self.pin_patch.stop)
        self.bundle = self.root / 'bundle'
        self.bundle.mkdir()
        self.manifest = {'format': 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1', 'batches': [],
            'unresolved_source_vs_dest_conflicts': {
                'web_dev.inscripcions': 1, 'web_dev.params': 1, 'gestio_dev.estat': 1,
                'intra_dev.usuaris': 1, 'intra_dev.params': 1}}
        self.manifest_path = self.bundle / 'manifest.json'
        self.manifest_path.write_text(json.dumps(self.manifest))
        self.output = self.root / 'dossier'

    def _pin(self):
        self.pins.write_text(json.dumps({'sources': {
            key: {'filename': path.name, 'sha256': commercial.sha256(path)}
            for key, path in self.inputs.items()}}))

    def build(self, scope=None):
        return dossier.build(self.bundle, self.inputs,
            scope or ['web_dev.inscripcions', 'gestio_dev.estat', 'intra_dev.usuaris'], self.output)

    def rows(self):
        return [json.loads(line) for line in (self.output / 'divergences.jsonl').read_text().splitlines()]

    def test_actionable_private_rows_keep_exact_scope_and_global_counts(self):
        before = self.manifest_path.read_bytes()
        report = self.build()
        self.assertEqual((report['dossier_rows'], report['global_initial_conflict_rows'],
                          report['outside_scope_initial_conflict_rows']), (3, 5, 2))
        web = next(row for row in self.rows() if row['table'] == 'web_dev.inscripcions')
        self.assertEqual(web['primary_key'], {'ID': '1'})
        name = next(field for field in web['changed_fields'] if field['column'] == 'NOM')
        self.assertEqual(name['source_projected']['sql_literal'], "'original-name'")
        self.assertEqual(name['initial_target']['sql_literal'], "'target-name'")
        self.assertFalse(report['application_allowed'])
        self.assertFalse(report['manual_acceptance_of_divergent_values_allowed'])
        self.assertEqual(self.manifest_path.read_bytes(), before)
        self.assertEqual(self.output.stat().st_mode & 0o777, 0o700)
        for file in self.output.iterdir():
            self.assertEqual(file.stat().st_mode & 0o777, 0o600)
            self.assertNotEqual(file.suffix, '.sql')

    def test_credentials_and_configuration_values_or_hashes_never_escape(self):
        report = self.build()
        contents = ''.join(path.read_text() for path in self.output.iterdir())
        for secret in ('source-password', 'target-password', 'reversible-source-password',
                       'intra-target-password', 'source-config-secret', 'target-config-secret',
                       'intra-source-config', 'intra-target-config'):
            self.assertNotIn(secret, contents)
            self.assertNotIn(hashlib.sha256(secret.encode()).hexdigest(), contents)
        self.assertEqual(report['field_counts']['redacted_changed_fields'], 2)
        for row in self.rows():
            for field in row['changed_fields']:
                if field['column'] == 'PASSWORD':
                    self.assertEqual(field['source_projected'], {'redacted': True})
                    self.assertEqual(field['initial_target'], {'redacted': True})

    def test_configuration_and_other_owner_scope_are_rejected(self):
        for name in ('web_dev.params', 'intra_dev.params', 'gestio_dev.factures',
                     'gestio_dev.intranet', 'intra_dev.intra_user_role'):
            with self.subTest(name=name), self.assertRaises((dossier.Stop, conflicts.Stop)):
                self.build([name])
        self.assertFalse(self.output.exists())

    def test_single_column_existing_comparator_preserves_approved_projection(self):
        src, web = self.inputs['legacy_gestio'], self.inputs['web_dev']
        dump(src, [('inscripcions', ['ID', 'PHONE', 'NOM'], [['1', '123', "'before'"]]),
                   ('estat', ['ID', 'NOM'], [['3', "'source-admin'"]]),
                   ('params', ['ID', 'VALOR'], [['9', "'source-config-secret'"]])])
        dump(web, [('inscripcions', ['ID', 'PHONE', 'NOM'], [['1', "'123'", "'after'"]]),
                   ('params', ['ID', 'VALOR'], [['9', "'target-config-secret'"]])])
        src.write_text('CREATE TABLE `inscripcions` (\n `ID` int,\n `PHONE` int,\n `NOM` varchar(40)\n);\n' + src.read_text())
        web.write_text('CREATE TABLE `inscripcions` (\n `ID` int,\n `PHONE` varchar(40),\n `NOM` varchar(40)\n);\n' + web.read_text())
        self._pin()
        self.build(['web_dev.inscripcions'])
        row = self.rows()[0]
        self.assertEqual([item['column'] for item in row['changed_fields']], ['NOM'])
        equivalent = row['approved_projection_fields']
        self.assertEqual(len(equivalent), 1)
        self.assertEqual(equivalent[0]['comparison'], 'APPROVED_INTEGER_TO_TEXT_PROJECTION')
        self.assertEqual(equivalent[0]['source_projected']['sql_literal'], '123')
        self.assertEqual(equivalent[0]['initial_target']['sql_literal'], "'123'")

    def _commercial_temporal_fixture(self, before, after, source_type='datetime(6)',
                                     target_type='datetime(6)', *, integer_projection=False):
        columns = ['ID', 'NOM', 'STAMP'] + (['PHONE'] if integer_projection else [])
        source_values = ['1', "'before'", before] + (['123'] if integer_projection else [])
        target_values = ['1', "'after'", after] + (["'123'"] if integer_projection else [])
        for key, values, dtype in (('legacy_gestio', source_values, source_type),
                                   ('web_dev', target_values, target_type)):
            config = "'source-config-secret'" if key == 'legacy_gestio' else "'target-config-secret'"
            extras = [('params', ['ID', 'VALOR'], [['9', config]])]
            if key == 'legacy_gestio':
                extras.append(('estat', ['ID', 'NOM'], [['3', "'source-admin'"]]))
            path = self.inputs[key]
            dump(path, [('inscripcions', columns, [values]), *extras])
            phone = ',\n `PHONE` ' + ('int' if key == 'legacy_gestio' else 'varchar(40)') if integer_projection else ''
            path.write_text('CREATE TABLE `inscripcions` (\n `ID` int,\n'
                            ' `NOM` varchar(40),\n `STAMP` ' + dtype + phone + '\n);\n' + path.read_text())
        self._pin()

    def test_mixed_commercial_build_separates_temporal_and_integer_equivalence(self):
        self._commercial_temporal_fixture("'2026-01-02 12:34:56.000000'",
                                          "'2026-01-02 12:34:56'", integer_projection=True)
        report = self.build(['web_dev.inscripcions'])
        row = self.rows()[0]
        self.assertEqual([item['column'] for item in row['changed_fields']], ['NOM'])
        self.assertEqual([item['column'] for item in row['approved_projection_fields']], ['PHONE'])
        self.assertEqual([item['column'] for item in row['temporal_equivalent_fields']], ['STAMP'])
        self.assertEqual(row['temporal_equivalent_fields'][0]['comparison'], 'EXACT_TEMPORAL_EQUIVALENCE')
        self.assertEqual(report['field_counts']['changed_fields'], 1)
        self.assertEqual(report['field_counts']['approved_projection_fields'], 1)
        self.assertEqual(report['field_counts']['temporal_equivalent_fields'], 1)

    def test_mixed_intra_build_keeps_scalar_policy_and_credential_redaction(self):
        for key, stamp, number in (('intranet_original', "'2026-01-02 12:34:56.000000'", '123'),
                                    ('intra_dev', "'2026-01-02 12:34:56'", "'123'")):
            path = self.inputs[key]
            password = "'reversible-source-password'" if key == 'intranet_original' else "'intra-target-password'"
            config = "'intra-source-config'" if key == 'intranet_original' else "'intra-target-config'"
            dump(path, [('usuaris', ['ID', 'PASSWORD', 'ROLS', 'STAMP', 'NUMBER'],
                          [['7', password, "'0'", stamp, number]]),
                        ('params', ['ID', 'VALOR'], [['8', config]])])
            number_type = 'int' if key == 'intranet_original' else 'varchar(40)'
            path.write_text('CREATE TABLE `usuaris` (\n `ID` int,\n `PASSWORD` varchar(40),\n'
                            ' `ROLS` varchar(40),\n `STAMP` datetime(6),\n `NUMBER` ' + number_type + '\n);\n' + path.read_text())
        self._pin()
        report = self.build(['intra_dev.usuaris'])
        row = self.rows()[0]
        self.assertEqual([item['column'] for item in row['changed_fields']], ['PASSWORD', 'NUMBER'])
        self.assertEqual(row['approved_projection_fields'], [])
        self.assertEqual([item['column'] for item in row['temporal_equivalent_fields']], ['STAMP'])
        self.assertEqual(row['changed_fields'][0]['source_projected'], {'redacted': True})
        self.assertEqual(row['changed_fields'][0]['initial_target'], {'redacted': True})
        self.assertEqual(report['field_counts']['approved_projection_fields'], 0)

    def test_mixed_build_temporal_controls_remain_real_changes(self):
        cases = [
            ('microsecond', "'2026-01-02 12:34:56.000001'", "'2026-01-02 12:34:56'", 'datetime(6)', 'datetime(6)'),
            ('text', "'2026-01-02 12:34:56.000000'", "'2026-01-02 12:34:56'", 'varchar(64)', 'varchar(64)'),
            ('source_text', "'2026-01-02 12:34:56.000000'", "'2026-01-02 12:34:56'", 'varchar(64)', 'datetime(6)'),
            ('precision_loss', "'2026-01-02 12:34:56.123456'", "'2026-01-02 12:34:56.123'", 'datetime(6)', 'datetime(3)'),
            ('invalid_precision', "'2026-01-02 12:34:56.000000'", "'2026-01-02 12:34:56'", 'datetime(7)', 'datetime(6)'),
            ('null_empty', 'NULL', "''", 'datetime(6)', 'datetime(6)'),
            ('null_zero', 'NULL', "'0000-00-00 00:00:00'", 'datetime(6)', 'datetime(6)'),
        ]
        for label, before, after, source_type, target_type in cases:
            with self.subTest(label=label):
                self._commercial_temporal_fixture(before, after, source_type, target_type)
                self.output = self.root / ('dossier-' + label)
                report = self.build(['web_dev.inscripcions'])
                row = self.rows()[0]
                self.assertEqual([item['column'] for item in row['changed_fields']], ['NOM', 'STAMP'])
                self.assertNotIn('temporal_equivalent_fields', row)
                self.assertNotIn('temporal_equivalent_fields', report['field_counts'])

    def test_capture_with_only_temporal_equivalence_is_refused(self):
        record = {'pk': ['ID'], 'columns': ['ID', 'STAMP'],
                  'values': ['1', "'2026-01-02 12:34:56.000000'"], 'reason': 'changed_existing'}
        current = {'ID': '1', 'STAMP': "'2026-01-02 12:34:56'"}
        metadata = {'STAMP': {'DATA_TYPE': 'datetime', 'DATETIME_PRECISION': 6,
                               'TEMPORAL_DECLARATION_VALID': True}}
        with self.assertRaisesRegex(dossier.Stop, 'NO_DIVERGENT_FIELD'):
            dossier._row('web_dev.inscripcions', record, current,
                         {'STAMP': 'datetime'}, {'STAMP': 'datetime'}, metadata, metadata)

    def test_null_empty_zero_zero_date_and_absent_are_distinct(self):
        record = {'pk': ['ID'], 'columns': ['ID', 'A', 'B', 'C', 'D', 'E'],
                  'values': ['1', 'NULL', "''", '0', "'0000-00-00'", "'source'"],
                  'reason': 'source_columns_absent_in_target_review'}
        current = {'ID': '1', 'A': "''", 'B': '0', 'C': 'NULL', 'D': 'NULL',
                   'TARGET_ONLY': "'not-exported'", 'API_TOKEN': "'not-exported-secret'"}
        row = dossier._row('web_dev.inscripcions', record, current, {}, {})
        fields = {item['column']: item for item in row['changed_fields']}
        self.assertEqual(fields['A']['source_projected'], {'state': 'NULL', 'sql_literal': 'NULL'})
        self.assertEqual(fields['B']['source_projected']['sql_literal'], "''")
        self.assertEqual(fields['C']['source_projected']['sql_literal'], '0')
        self.assertEqual(fields['D']['source_projected']['sql_literal'], "'0000-00-00'")
        self.assertEqual(fields['E']['initial_target'], {'state': 'COLUMN_ABSENT'})
        self.assertEqual(fields['E']['comparison'], 'TARGET_COLUMN_ABSENT')
        self.assertEqual(row['initial_target_only_columns'], ['API_TOKEN', 'TARGET_ONLY'])
        self.assertNotIn('not-exported', json.dumps(row))

    def test_sensitive_primary_key_is_refused_without_export(self):
        for key in ('PASSWORD', 'API_KEY', 'access_token', 'CLAU'):
            with self.subTest(key=key), self.assertRaisesRegex(dossier.Stop, 'SENSITIVE_PRIMARY'):
                dossier._key('web_dev', {key: "'secret-pk'"}, [key])

    def test_secret_name_policy_redacts_aliases_without_redacting_author(self):
        for column in ('PASSWORD', 'password_hash', 'PWD', 'AUTH_TOKEN', 'api_key', 'clau', 'secret', 'SALT', 'CREDENCIAL'):
            self.assertTrue(dossier._secret_column(column))
        for column in ('AUTOR', 'PAGAT', 'VALORACIO', 'ID_CURS'):
            self.assertFalse(dossier._secret_column(column))

    def test_no_overwrite_existing_output_or_output_symlink(self):
        self.output.mkdir()
        sentinel = self.output / 'keep'
        sentinel.write_text('preserve')
        with self.assertRaisesRegex(dossier.Stop, 'ALREADY_EXISTS'):
            self.build()
        self.assertEqual(sentinel.read_text(), 'preserve')
        link = self.root / 'output-link'
        link.symlink_to(self.output, target_is_directory=True)
        with self.assertRaisesRegex(dossier.Stop, 'SYMLINK'):
            dossier.build(self.bundle, self.inputs, ['web_dev.inscripcions'], link)

    def test_repo_output_is_rejected_before_creating_it(self):
        inside = dossier.HERE / 'must-not-create-private-dossier'
        self.assertFalse(inside.exists())
        with self.assertRaises(ValueError):
            dossier.build(self.bundle, self.inputs, ['web_dev.inscripcions'], inside)
        self.assertFalse(inside.exists())

    def test_changed_pinned_input_and_changed_manifest_fail_before_output(self):
        self.inputs['web_dev'].write_text(self.inputs['web_dev'].read_text() + '-- changed\n')
        with self.assertRaisesRegex(conflicts.Stop, 'PINNED_INPUT_CHANGED'):
            self.build()
        self.assertFalse(self.output.exists())
        self._pin()
        original = dossier._target_rows
        def tamper(*args):
            result = original(*args)
            value = json.loads(self.manifest_path.read_text())
            value['status'] = 'changed-after-reconstruction'
            self.manifest_path.write_text(json.dumps(value))
            return result
        with patch.object(dossier, '_target_rows', side_effect=tamper), \
                self.assertRaisesRegex(dossier.Stop, 'MANIFEST_OR_IMPLEMENTATION_CHANGED'):
            self.build()
        self.assertFalse(self.output.exists())

    def test_capture_without_current_initial_row_is_not_reclassified(self):
        fake_expected = {'web_dev.inscripcions': [{
            'columns': ['ID', 'NOM'], 'pk': ['ID'], 'values': ['999', "'missing'"],
            'reason': 'changed_existing'}]}
        with self.assertRaisesRegex(dossier.Stop, 'TARGET_ROW_ABSENT'):
            dossier._target_rows(self.inputs, fake_expected)

    def test_duplicate_initial_target_pk_is_rejected(self):
        path = self.inputs['web_dev']
        path.write_text(path.read_text() + "INSERT INTO `inscripcions` (`ID`, `NOM`) VALUES\n(1, 'duplicate');\n")
        expected = {'web_dev.inscripcions': [{
            'columns': ['ID', 'NOM'], 'pk': ['ID'], 'values': ['1', "'original'"],
            'reason': 'changed_existing'}]}
        with self.assertRaisesRegex(dossier.Stop, 'PK_DUPLICATED'):
            dossier._target_rows(self.inputs, expected)

    def test_unreviewed_primary_layout_is_refused_even_with_an_ordinary_name(self):
        expected = {'web_dev.inscripcions': [{
            'columns': ['ID', 'NOM'], 'pk': ['NOM'], 'values': ['1', "'could-be-a-secret'"],
            'reason': 'changed_existing'}]}
        with self.assertRaisesRegex(dossier.Stop, 'PRIMARY_KEY_NOT_REVIEWED'):
            dossier._target_rows(self.inputs, expected)

    def test_output_data_tamper_never_produces_valid_summary(self):
        original = dossier.private_io.write
        def tamper(path, text):
            result = original(path, text)
            if path.name == 'divergences.jsonl':
                result.write_text('changed-output')
            return result
        with patch.object(dossier.private_io, 'write', side_effect=tamper), \
                self.assertRaisesRegex(dossier.Stop, 'OUTPUT_DATA_CHANGED'):
            self.build()
        self.assertFalse((self.output / 'dossier_summary.json').exists())

    def test_intra_projected_password_is_redacted_but_role_value_is_actionable(self):
        self.build(['intra_dev.usuaris'])
        row = self.rows()[0]
        fields = {item['column']: item for item in row['changed_fields']}
        self.assertEqual(fields['PASSWORD']['source_projected'], {'redacted': True})
        self.assertEqual(fields['PASSWORD']['initial_target'], {'redacted': True})
        self.assertEqual(fields['ROLS']['source_projected']['sql_literal'], "'0'")
        self.assertEqual(fields['ROLS']['initial_target']['sql_literal'], "'42'")
        self.assertNotIn('reversible-source-password', json.dumps(row))

    def test_empty_captured_scope_is_not_reported_as_ready(self):
        result = self.build(['web_dev.preu'])
        self.assertEqual(result['dossier_rows'], 0)
        self.assertFalse(result['ready_for_cutover'])
        self.assertEqual(self.rows(), [])

    def test_cli_errors_are_constant_and_contain_no_private_literal(self):
        import contextlib
        import io
        import sys
        stdout = io.StringIO()
        argv = ['dossier', '--source-dir', str(self.root), '--bundle', str(self.bundle),
                '--only-table', 'web_dev.params', '--out-private', str(self.output)]
        with patch.object(sys, 'argv', argv), contextlib.redirect_stdout(stdout):
            self.assertEqual(dossier.main(), 2)
        self.assertEqual(stdout.getvalue().strip(), 'PRIVATE_DIVERGENCE_DOSSIER_BLOCKED_REVIEW_INPUTS')


if __name__ == '__main__':
    unittest.main()
