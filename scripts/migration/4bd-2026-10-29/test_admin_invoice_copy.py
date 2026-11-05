"""Pinned, missing-only administrative invoice copies; no fiscal writer or DB."""
from copy import deepcopy
import hashlib
import json
import os
from pathlib import Path
import socket
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import reconcile_administrative_invoice_history as history
import nonfiscal_batch_runner as runner
from test_administrative_invoice_history import dump


TYPES = {column: 'varchar(255)' for column in history.COPY_COLUMNS}
TYPES.update({column: 'int' for column in ('id', 'factura_relacionada', 'any', 'ordre',
                                         'num_comanda', 'hores', 'E_FACT')})
TYPES.update({'tipus': 'varchar(1)', 'num': 'varchar(12)', 'entitat': 'varchar(5)',
              'forma_pagament': 'varchar(10)', 'curs': 'varchar(7)',
              'import': 'decimal(12,2)', 'data': 'datetime', 'data_pagament': 'datetime',
              'generada': 'date', 'concepte1': 'longtext', 'concepte2': 'longtext'})


def copy_row(ident='1', **changes):
    record = {name: 'NULL' for name in history.COPY_COLUMNS}
    record.update({'id': str(ident), 'tipus': "'A'", 'any': '2026', 'ordre': str(ident),
                   'num': "'A2026/" + str(ident) + "'", 'data': "'2026-10-15 09:30:00'",
                   'data_pagament': "'2026-10-01 09:30:00'", 'rao': "'SYNTHETIC_PRIVATE_NAME'",
                   'concepte1': "'Synthetic historical invoice'", 'concepte2': "'kept whole'",
                   'import': '25.00', 'entitat': "'ASSO'", 'forma_pagament': "'LEGACY'",
                   'curs': "'2026-27'", 'hores': '10', 'E_FACT': '0'})
    record.update(changes)
    return record


def copy_dump(path, rows):
    dump(path, rows, types=TYPES)


def pin_inputs(path, original, target):
    path.write_text(json.dumps({'sources': {
        'legacy_gestio': {'sha256': history.source.sha256(original)},
        'gestio_dev': {'sha256': history.source.sha256(target)}}}))


class AdministrativeMissingCopy(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='admin-missing-copy-')
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.original = self.root / 'original.sql'
        self.target = self.root / 'initial-target.sql'
        self.pins = self.root / 'pins.json'
        self.original_rows = [copy_row('1', observacions="'original protected note'"),
                              copy_row('2', concepte2="'" + 'long text ' * 40 + "'"),
                              copy_row('3', tipus="'R'", num="'R2026/3'", **{'import': '-25.00'})]
        self.target_rows = [copy_row('1', observacions="'existing protected note'")]
        self.rewrite()
        context = patch.object(history, 'PINS', self.pins)
        context.start(); self.addCleanup(context.stop)
        for owner, name in ((socket, 'create_connection'), (socket.socket, 'connect'),
                            (socket.socket, 'connect_ex')):
            context = patch.object(owner, name, side_effect=AssertionError('REAL_CONNECTION_FORBIDDEN'))
            context.start(); self.addCleanup(context.stop)

    def rewrite(self):
        copy_dump(self.original, self.original_rows)
        copy_dump(self.target, self.target_rows)
        pin_inputs(self.pins, self.original, self.target)

    def prepare(self, label='bundle', batch_size=100):
        output = self.root / label
        report = history.prepare_missing_copy(self.original, self.target,
            history.source.sha256(self.target), output, batch_size)
        return output, report

    def load(self, output, report):
        return history.load_missing_copy_bundle(output, report['manifest_sha256'])

    def test_missing_raw_records_only_long_description_and_negative_R_preserved(self):
        output, report = self.prepare()
        self.assertEqual(report['counts'], {'source_rows': 3, 'initial_destination_rows': 1,
            'initial_matching_rows': 0, 'initial_missing_rows': 2,
            'preserved_initial_divergent_rows': 1, 'initial_target_only_rows': 0})
        plan = self.load(output, report)
        payload = next(iter(plan.payloads.values())).decode()
        records = [json.loads(line) for line in payload.splitlines()]
        self.assertEqual([dict(zip(record['columns'], record['values'])) for record in records],
                         self.original_rows[1:])
        self.assertTrue(all(record['columns'] == list(history.COPY_COLUMNS) and record['pk'] == ['id']
                            for record in records))
        self.assertFalse(any(record['values'][0] == '1' for record in records))
        aggregate = json.dumps(report)
        self.assertNotIn('SYNTHETIC_PRIVATE_NAME', aggregate)
        self.assertFalse(report['SIF_connection_or_import_authorized'])
        self.assertFalse(report['application_allowed'])
        self.assertTrue(report['no_connections_made'])
        self.assertEqual(report['files_sha256'], {str(path.relative_to(output)):
            hashlib.sha256(path.read_bytes()).hexdigest() for path in output.rglob('*') if path.is_file()})
        self.assertTrue(all(path.stat().st_mode & 0o777 == (0o700 if path.is_dir() else 0o600)
                            for path in [output, *output.rglob('*')]))

    def test_multiple_batches_have_exact_private_inventory_and_deterministic_content(self):
        first, report = self.prepare('first', 1)
        second, again = self.prepare('second', 1)
        self.assertEqual(report['batches'], 2)
        self.assertEqual(report['files_sha256'], again['files_sha256'])
        self.assertEqual(self.load(first, report).manifest, self.load(second, again).manifest)

    def test_external_manifest_anchor_required_and_changed_rows_cannot_be_reblessed(self):
        output, report = self.prepare()
        for bad in (None, '', '0' * 64):
            with self.assertRaises((history.Stop, TypeError)):
                history.load_missing_copy_bundle(output, bad)
        data = output / next(name for name in report['files_sha256'] if name.endswith('.jsonl'))
        lines = data.read_text().splitlines(); record = json.loads(lines[0])
        record['values'][record['columns'].index('import')] = '999.00'
        lines[0] = json.dumps(record, ensure_ascii=False, separators=(',', ':'))
        data.write_text('\n'.join(lines) + '\n')
        manifest_path = output / 'manifest.json'; manifest = json.loads(manifest_path.read_text())
        manifest['batches'][0]['sha256'] = history.source.sha256(data)
        manifest_path.write_text(json.dumps(manifest))
        with self.assertRaisesRegex(history.Stop, 'NOT_RECONSTRUCTED'):
            history.load_missing_copy_bundle(output, history.source.sha256(manifest_path))

    def test_manipulated_profile_scope_columns_and_source_authority_fail_before_connection(self):
        for field, value in [('format', 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1'),
                             ('decision_id', 'OTHER'), ('source_authority', 'EDIT_ALL'),
                             ('copy_columns', ['id']), ('copy_primary_key', ['num']),
                             ('existing_rows_may_be_overwritten', True),
                             ('SIF_connection_or_import_authorized', True)]:
            with self.subTest(field=field):
                output, report = self.prepare('changed-' + field)
                manifest_path = output / 'manifest.json'
                manifest = json.loads(manifest_path.read_text()); manifest[field] = value
                manifest_path.write_text(json.dumps(manifest))
                with self.assertRaises(history.Stop):
                    history.load_missing_copy_bundle(output, history.source.sha256(manifest_path))

    def test_duplicate_manifest_json_keys_are_rejected_even_under_matching_external_SHA(self):
        output, report = self.prepare()
        manifest_path = output / 'manifest.json'
        raw = manifest_path.read_text().replace('{', '{"status":"different",', 1)
        manifest_path.write_text(raw)
        with self.assertRaisesRegex(history.Stop, 'DUPLICATE_JSON_KEY'):
            history.load_missing_copy_bundle(output, history.source.sha256(manifest_path))

    def test_only_approved_original_and_initial_target_snapshots_define_the_cohort(self):
        before = self.original.read_bytes()
        self.original.write_bytes(before + b'\n')
        with self.assertRaisesRegex(history.Stop, 'APPROVED_INITIAL_SNAPSHOTS'):
            self.prepare()
        self.original.write_bytes(before)
        with self.assertRaisesRegex(history.Stop, 'APPROVED_INITIAL_SNAPSHOTS'):
            history.prepare_missing_copy(self.original, self.target, '0' * 64, self.root / 'bad-target')

    def test_input_or_code_drift_after_loading_revokes_the_plan(self):
        output, report = self.prepare()
        plan = self.load(output, report)
        self.original.write_bytes(self.original.read_bytes() + b'\n')
        with self.assertRaisesRegex(history.Stop, 'SOURCE_OR_CODE_CHANGED'):
            plan.assert_unchanged()
        self.rewrite()
        plan = self.load(output, report)
        with patch.object(history, '_copy_implementation', return_value={}):
            with self.assertRaisesRegex(history.Stop, 'SOURCE_OR_CODE_CHANGED'):
                plan.assert_unchanged()

    def test_duplicate_null_and_noncanonical_source_IDs_are_not_silently_projected(self):
        for replacement in ('NULL', "'2'", '02', '2.0'):
            with self.subTest(id=replacement):
                self.original_rows[1]['id'] = replacement; self.rewrite()
                with self.assertRaises(history.Stop):
                    self.prepare('bad-' + replacement.replace("'", 'x'))
        self.original_rows[1]['id'] = '1'; self.rewrite()
        with self.assertRaisesRegex(history.Stop, 'AMBIGUOUS'):
            self.prepare('duplicate')

    def test_source_and_target_invoice_number_collisions_are_issuer_aware(self):
        self.original_rows[1]['num'] = self.original_rows[0]['num']; self.rewrite()
        with self.assertRaisesRegex(history.Stop, 'NUMBER_COLLISION'):
            self.prepare('source-collision')
        self.original_rows[1] = copy_row('2')
        self.target_rows.append(copy_row('99', num="'A2026/2'")); self.rewrite()
        with self.assertRaisesRegex(history.Stop, 'NUMBER_COLLISION'):
            self.prepare('target-collision')
        self.target_rows[-1]['entitat'] = "'OTHER'"; self.rewrite()
        _, report = self.prepare('other-issuer')
        self.assertEqual(report['counts']['initial_missing_rows'], 2)

    def test_sequence_collision_is_detected_even_when_visible_number_differs(self):
        self.target_rows.append(copy_row('99', ordre='2', num="'ALT2026/2'")); self.rewrite()
        with self.assertRaisesRegex(history.Stop, 'NUMBER_COLLISION'):
            self.prepare()

    def test_modes_missing_unsupported_or_changed_are_not_decoded_as_ordinary_strings(self):
        for prefix in ('', 'SET SQL_MODE="NO_BACKSLASH_ESCAPES";\n'):
            self.rewrite()
            self.original.write_text(prefix + '\n'.join(self.original.read_text().splitlines()[1:]))
            pin_inputs(self.pins, self.original, self.target)
            with self.assertRaises(history.Stop):
                self.prepare('mode-' + str(len(prefix)))

    def test_artifact_symlinks_hardlinks_extras_and_public_modes_fail_closed(self):
        output, report = self.prepare()
        plan = self.load(output, report)
        extra = output / 'unexpected.json'; extra.write_text('{}'); extra.chmod(0o600)
        with self.assertRaisesRegex(history.Stop, 'FILE_SET_CHANGED'):
            plan.assert_unchanged()
        extra.unlink()
        data = output / next(iter(plan.payloads)); saved = self.root / 'saved-private.jsonl'
        saved.write_bytes(data.read_bytes()); data.unlink(); data.symlink_to(saved)
        with self.assertRaisesRegex(history.Stop, 'SYMLINK'):
            plan.assert_unchanged()
        data.unlink(); os.link(saved, data); data.chmod(0o600)
        with self.assertRaisesRegex(history.Stop, 'PRIVATE_ARTIFACT_CHANGED'):
            plan.assert_unchanged()
        data.unlink(); data.write_bytes(saved.read_bytes()); data.chmod(0o644)
        with self.assertRaisesRegex(history.Stop, 'PRIVATE_ARTIFACT_CHANGED'):
            plan.assert_unchanged()

    def test_metadata_drift_is_review_but_added_runtime_columns_are_not_source_authority(self):
        output, report = self.prepare(); plan = self.load(output, report)
        metadata = deepcopy(plan.manifest['target_column_metadata'])
        metadata['runtime_only'] = {'DATA_TYPE': 'blob', 'DATETIME_PRECISION': None,
                                    'IS_NULLABLE': 'YES', 'COLUMN_DEFAULT': None,
                                    'EXTRA': '', 'GENERATION_EXPRESSION': ''}
        plan.validate_metadata(metadata)
        metadata['runtime_only']['COLUMN_DEFAULT'] = 'ACTIVE'
        with self.assertRaisesRegex(history.Stop, 'RUNTIME_COLUMN_REQUIRES_REVIEW'):
            plan.validate_metadata(metadata)
        metadata['runtime_only']['COLUMN_DEFAULT'] = None
        metadata['import']['DATA_TYPE'] = 'varchar'
        with self.assertRaisesRegex(history.Stop, 'TYPE_OR_PRECISION_CHANGED'):
            plan.validate_metadata(metadata)
        metadata = deepcopy(plan.manifest['target_column_metadata'])
        metadata['data']['DATETIME_PRECISION'] = 6
        with self.assertRaisesRegex(history.Stop, 'TYPE_OR_PRECISION_CHANGED'):
            plan.validate_metadata(metadata)

    def test_generic_runner_and_unanchored_or_combined_profile_still_reject_invoices(self):
        output, report = self.prepare()
        with self.assertRaisesRegex(runner.Stop, 'INVALID_PACKAGE_MANIFEST'):
            runner.process(output, 'dry-run', None, 0)
        for arguments in ({'administrative_copy': True},
                          {'expected_administrative_manifest_sha256': report['manifest_sha256']},
                          {'administrative_copy': True,
                           'expected_administrative_manifest_sha256': report['manifest_sha256'],
                           'update_plan': self.root / 'no-updates.json'}):
            with self.assertRaises(runner.Stop):
                runner.process(output, 'dry-run', None, 0, **arguments)
        sql = self.root / 'invoice.sql'
        record = self.original_rows[1]
        sql.write_text('USE `gestio_dev`;\n' + history.source.sql_insert('factures', record, ['id']))
        with self.assertRaisesRegex(runner.Stop, 'FISCAL_OR_RUNTIME'):
            list(runner.source_records(sql, {'gestio_dev': {'factures': ['id']}}))


if __name__ == '__main__':
    unittest.main()
