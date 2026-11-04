"""Synthetic offline tests of the administrative invoice mirror comparison."""
import json
import copy
from decimal import Decimal
import os
from pathlib import Path
import sys
import tempfile
import unittest
import zipfile
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import reconcile_administrative_invoice_history as history


def row(ident='1', **changes):
    value = {column: 'NULL' for column in history.material.INVOICE_COLUMNS}
    value.update({'id': ident, 'num': "'SYNTHETIC_DOC_NOT_FOR_REPORT'",
                  'rao': "'SYNTHETIC_NAME_NOT_FOR_REPORT'", 'import': '25.00'})
    value.update(changes)
    return value


def dump(path, rows, *, fields=None, types=None):
    fields = list(fields or history.material.INVOICE_COLUMNS)
    types = types or {}
    lines = ['SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";', 'CREATE TABLE `factures` (',
             ',\n'.join('  `' + name + '` ' + types.get(name, 'varchar(200)') + ' NULL' for name in fields),
             ');']
    if rows:
        lines.append('INSERT INTO `factures` (' + ', '.join('`' + name + '`' for name in fields) + ') VALUES')
        for i, record in enumerate(rows):
            lines.append('(' + ', '.join(record[name] for name in fields) + (');' if i == len(rows) - 1 else '),'))
    path.write_text('\n'.join(lines) + '\n')


ALIAS_UUID = '11111111-2222-4333-8444-555555555555'


def sql_string(value):
    return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"


def alias_snapshot_rows():
    payload = {'decision': history.ARCHIVE_DECISION, 'archive_namespace': 'D',
               'num_visible': 'D2020/1', 'uuid_factura': ALIAS_UUID,
               'internal_year': 2020, 'technical_ordinal': 1,
               'legacy_source': {'legacy_type': 'A', 'legacy_year': 2020,
                                 'legacy_sequence': 1, 'original_number': 'A2020/1'}}
    return {
        'fact_rels': [{'SOURCE_TYPE': 'HISTORIC_WEB_FACTURES', 'SOURCE_ID': Decimal(1),
                       'RELATION_TYPE': 'HISTORIC_LINK', 'UUID_FACTURA': ALIAS_UUID}],
        'factura': [{'UUID_FACTURA': ALIAS_UUID, 'NUM_VISIBLE': 'D2020/1', 'TIPUS_SERIE': 'D',
                     'ESTAT_FACTURA': 'HISTORICAL', 'ESTAT_AEAT': 'NO_VERIFACTU', 'SOURCE_CHANNEL': 'MIGRACIO'}],
        'operational_event': [{'UUID_FACTURA': ALIAS_UUID, 'OPERATION_TYPE': 'HISTORICAL_ALIAS_IMPORT',
                              'SOURCE_TYPE': 'HISTORIC_WEB_FACTURES', 'SOURCE_ID': '1',
                              'REASON_CODE': 'APPROVED_LEGACY_ALIAS', 'STATUS': 'COMPLETED',
                              'AFTER_SNAPSHOT_JSON': json.dumps(payload, sort_keys=True)}],
        'sif_audit_event': [{'RESOURCE_TYPE': 'FACTURA', 'RESOURCE_ID': ALIAS_UUID,
                            'ACTION': 'IMPORT_HISTORICAL_ALIAS', 'RESULT': 'SUCCEEDED',
                            'REASON_CODE': 'APPROVED_LEGACY_ALIAS',
                            'CHANGESET_JSON': json.dumps(payload, sort_keys=True)}],
    }


def write_alias_snapshot(path, tables, *, omit_column=None):
    lines = ['SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";']
    for table, columns in history.ALIAS_COLUMNS.items():
        columns = [column for column in columns if (table, column) != omit_column]
        lines += ['CREATE TABLE `' + table + '` (',
                  ',\n'.join('  `' + column + '` ' +
                            ('bigint' if (table, column) == ('fact_rels', 'SOURCE_ID') else 'varchar(2000)') +
                            ' NULL' for column in columns),
                  ');']
        records = tables.get(table, [])
        if records:
            lines.append('INSERT INTO `' + table + '` (' + ', '.join('`' + column + '`' for column in columns) + ') VALUES')
            for i, record in enumerate(records):
                values = ['NULL' if record[column] is None else str(record[column])
                          if isinstance(record[column], Decimal) else sql_string(record[column])
                          for column in columns]
                lines.append('(' + ', '.join(values) + (');' if i == len(records) - 1 else '),'))
    path.write_text('\n'.join(lines) + '\n')


class AdministrativeHistory(unittest.TestCase):
    def setUp(self):
        self.folder = tempfile.TemporaryDirectory(prefix='admin-history-')
        self.addCleanup(self.folder.cleanup)
        self.root = Path(self.folder.name)
        self.original = self.root / 'original.sql'
        self.target = self.root / 'target.sql'
        dump(self.original, [row()])
        dump(self.target, [row()])
        self.pins = self.root / 'source_snapshots.json'
        self.patch_pins = patch.object(history, 'PINS', self.pins)
        self.patch_pins.start()
        self.addCleanup(self.patch_pins.stop)
        self.pin_original()

    def pin_original(self):
        self.pins.write_text(json.dumps({'sources': {'legacy_gestio': {'sha256': history.source.sha256(self.original)}}}))

    def reconcile(self, name='review', *, target_sha=None):
        return history.reconcile(self.original, self.target,
            history.source.sha256(self.target) if target_sha is None else target_sha, self.root / name)

    def test_all_24_fields_and_existing_id_compared_without_calling_a_writer(self):
        with patch.object(history.source, 'build', side_effect=AssertionError('must not generate deltas')), \
                patch.object(history.material, 'prepare', side_effect=AssertionError('must not prepare fiscal payload')):
            report = self.reconcile()
        self.assertEqual(len(report['original_columns']), 24)
        self.assertEqual(report['original_pk'], ['id'])
        self.assertEqual(report['totals']['matching_rows'], 1)
        self.assertTrue(report['all_original_literals_match'])
        self.assertTrue(report['raw_literal_one_to_one_mirror'])
        self.assertTrue(report['review_required'])
        self.assertTrue(report['no_connections_made'])
        for gate in ('application_allowed', 'fiscal_import_authorized', 'historical_reconciliation_complete',
                     'fiscal_reconciliation_complete', 'ready_for_cutover', 'schema_readiness_certified', 'sql_deltas_created'):
            self.assertFalse(report[gate], gate)
        output = self.root / 'review/administrative_invoice_history.json'
        self.assertEqual(output.stat().st_mode & 0o777, 0o600)
        self.assertEqual(output.parent.stat().st_mode & 0o777, 0o700)
        text = output.read_text()
        self.assertNotIn('SYNTHETIC_DOC_NOT_FOR_REPORT', text)
        self.assertNotIn('SYNTHETIC_NAME_NOT_FOR_REPORT', text)
        self.assertEqual({p.name for p in output.parent.iterdir()}, {history.REPORT_FILE, history.CASE_FILE})
        private = output.parent/history.CASE_FILE
        self.assertEqual(private.stat().st_mode & 0o777, 0o600)
        self.assertEqual(private.read_bytes(), b'')
        self.assertEqual(report['private_review_jsonl']['records'], 0)
        self.assertFalse(report['contains_personal_data'])
        self.assertTrue(report['private_review_jsonl']['contains_personal_data'])

    def test_missing_divergent_target_only_and_all_fields_are_accounted(self):
        dump(self.original, [row('1'), row('2'), row('3')]); self.pin_original()
        dump(self.target, [row('1'), row('2', observacions="'changed synthetic'"), row('4')])
        report = self.reconcile(); counts = report['totals']
        self.assertEqual([counts[k] for k in ('source_rows','destination_rows','matching_rows','divergent_rows',
                                              'missing_rows','target_only_rows')], [3,3,1,1,1,1])
        self.assertEqual(report['divergent_field_counts'], {'observacions': 1})
        self.assertFalse(report['all_original_literals_match'])
        cases = [json.loads(line) for line in (self.root/'review'/history.CASE_FILE).read_text().splitlines()]
        self.assertEqual(len(cases), 3)
        different = next(case for case in cases if case['review_kind'] == 'SAME_ID_LITERAL_DIFFERENCE_REVIEW')
        self.assertEqual(different['raw_pk'], {'id': '2'})
        self.assertEqual(set(different['differing_fields']), {'observacions'})
        self.assertEqual(different['differing_fields']['observacions']['original_literal'], 'NULL')
        self.assertEqual(different['differing_fields']['observacions']['target_literal'], "'changed synthetic'")
        absent = next(case for case in cases if case['review_kind'] == 'ORIGINAL_ID_ABSENT_IN_TARGET')
        self.assertEqual(absent, {'review_kind': 'ORIGINAL_ID_ABSENT_IN_TARGET', 'raw_pk': {'id': '3'}})
        metadata = report['private_review_jsonl']
        self.assertEqual(metadata['bytes'], (self.root/'review'/history.CASE_FILE).stat().st_size)
        self.assertEqual(metadata['sha256'], history.source.sha256(self.root/'review'/history.CASE_FILE))

    def test_all_source_fields_matching_does_not_certify_target_only_rows_or_duplicates(self):
        dump(self.target, [row('1'), row('4'), row('4')])
        r = self.reconcile()
        self.assertTrue(r['all_original_literals_match'])
        self.assertFalse(r['raw_literal_one_to_one_mirror'])
        self.assertEqual(r['totals']['ambiguous_target_rows'], 2)
        self.assertTrue(r['review_required'])

    def test_duplicate_keys_retain_all_members_in_ambiguous_groups(self):
        dump(self.original, [row('1'), row('1'), row('2')]); self.pin_original()
        dump(self.target, [row('1'), row('2'), row('2', num="'another synthetic'"), row('4'), row('4')])
        report = self.reconcile(); c = report['totals']
        self.assertEqual(c['ambiguous_key_groups'], 3)
        self.assertEqual(c['ambiguous_source_rows'], 3)
        self.assertEqual(c['ambiguous_target_rows'], 5)
        self.assertEqual(c['source_duplicate_key_groups'], 1)
        self.assertEqual(c['target_duplicate_key_groups'], 2)
        self.assertEqual(c['matching_rows'], 0)
        self.assertFalse(report['all_original_literals_match'])
        cases = [json.loads(line) for line in (self.root/'review'/history.CASE_FILE).read_text().splitlines()]
        self.assertEqual(len(cases), 3)
        first = next(case for case in cases if case['raw_pk'] == {'id': '1'})
        self.assertEqual((first['original_row_count'], first['target_row_count']), (2,1))
        self.assertEqual(first['differing_fields'], {})
        second = next(case for case in cases if case['raw_pk'] == {'id': '2'})
        self.assertEqual(len(second['differing_fields']['num']['target_literals']), 2)
        self.assertFalse(second['source_or_target_choice_made'])

    def test_null_keys_are_review_rows_not_coalesced_matches(self):
        dump(self.original, [row('NULL'), row('NULL'), row('1')]); self.pin_original()
        dump(self.target, [row('NULL'), row('1')])
        c = self.reconcile()['totals']
        self.assertEqual((c['source_null_pk_rows'], c['target_null_pk_rows'], c['matching_rows']), (2,1,1))
        self.assertEqual(c['ambiguous_key_groups'], 0)

    def test_money_type_change_is_reported_without_rounding_or_projection(self):
        dump(self.original, [row()], types={'import': 'float(10,2)'}); self.pin_original()
        dump(self.target, [row()], types={'import': 'decimal(12,2)'})
        r = self.reconcile('equal')
        self.assertTrue(r['all_original_literals_match'])
        self.assertEqual(r['base_type_changes_review'], {'import': {'original_base_type': 'float', 'target_base_type': 'decimal'}})
        self.assertTrue(r['review_required']); self.assertFalse(r['fiscal_reconciliation_complete'])
        dump(self.target, [row(**{'import': '25.0'})], types={'import': 'decimal(12,2)'})
        r = self.reconcile('different')
        self.assertEqual(r['totals']['divergent_rows'], 1)
        self.assertEqual(r['divergent_field_counts'], {'import': 1})
        self.assertEqual(r['decimal_equal_literal_field_counts_review'], {'import': 1})
        self.assertEqual(r['totals']['rows_with_only_decimal_equal_literal_differences'], 1)
        self.assertFalse(r['all_original_literals_match'])

    def test_decimal_diagnostic_is_exact_and_does_not_collapse_real_or_quoted_differences(self):
        dump(self.original, [row('1', **{'import': '0.10'}), row('2', **{'import': '9007199254740993'}),
                             row('3', **{'import': '25.00'}), row('4', **{'import': '25.00'})]); self.pin_original()
        dump(self.target, [row('1', **{'import': '0.100'}), row('2', **{'import': '9007199254740992'}),
                           row('3', **{'import': "'25.00'"}), row('4', **{'import': '25.0', 'observacions': "'different'"})])
        r = self.reconcile()
        self.assertEqual(r['totals']['divergent_rows'], 4)
        self.assertEqual(r['decimal_equal_literal_field_counts_review'], {'import': 2})
        self.assertEqual(r['totals']['rows_with_only_decimal_equal_literal_differences'], 1)
        self.assertEqual(r['totals']['rows_with_other_literal_differences_review'], 3)
        self.assertFalse(r['all_original_literals_match'])

    def test_raw_pk_representation_is_not_coerced_to_mysql_identity(self):
        dump(self.original, [row('1')], types={'id': 'int'}); self.pin_original()
        dump(self.target, [row("'1'")], types={'id': 'varchar(30)'})
        c = self.reconcile()['totals']
        self.assertEqual((c['matching_rows'], c['missing_rows'], c['target_only_rows']), (0,1,1))

    def test_non_pk_integer_to_text_is_divergent_not_projected(self):
        dump(self.original, [row(ordre='4')], types={'ordre': 'int'}); self.pin_original()
        dump(self.target, [row(ordre="'4'")], types={'ordre': 'varchar(30)'})
        r = self.reconcile()
        self.assertEqual(r['totals']['divergent_rows'], 1)
        self.assertEqual(r['divergent_field_counts'], {'ordre': 1})

    def test_null_empty_spaces_and_escapes_are_not_normalized(self):
        dump(self.original, [row('1', observacions="'x'"), row('2'), row('3', observacions="'O\\'Brien'")]); self.pin_original()
        dump(self.target, [row('1', observacions="'x '"), row('2', observacions="''"), row('3', observacions="'O\\'Brien'")])
        r = self.reconcile()
        self.assertEqual((r['totals']['matching_rows'], r['totals']['divergent_rows']), (1,2))
        self.assertEqual(r['divergent_field_counts'], {'observacions': 2})

    def test_target_extra_columns_are_explicitly_outside_original_comparison(self):
        current = row(); current['extra_metadata'] = "'PRIVATE_NOT_FOR_REPORT'"
        dump(self.target, [current], fields=[*history.material.INVOICE_COLUMNS, 'extra_metadata'])
        r = self.reconcile()
        self.assertTrue(r['all_original_literals_match'])
        self.assertEqual(r['target_extra_columns_not_compared'], ['extra_metadata'])
        self.assertNotIn('PRIVATE_NOT_FOR_REPORT', json.dumps(r))
        self.assertFalse(r['schema_readiness_certified'])

    def test_empty_source_is_not_a_positive_mirror_certificate(self):
        dump(self.original, []); self.pin_original(); dump(self.target, [])
        r = self.reconcile()
        self.assertFalse(r['all_original_literals_match'])
        self.assertTrue(r['source_empty_requires_owner_review'])
        self.assertTrue(r['review_required'])

    def test_empty_target_with_ddl_counts_missing_instead_of_inventing_defaults(self):
        dump(self.target, [])
        r = self.reconcile()
        self.assertEqual(r['totals']['missing_rows'], 1)
        self.assertFalse(r['all_original_literals_match'])

    def test_explicit_hash_and_approved_original_are_required(self):
        for value in ('', 'A' * 64, 'f' * 64):
            with self.subTest(value=value), self.assertRaises(history.Stop):
                self.reconcile(target_sha=value)
        self.original.write_text(self.original.read_text() + '-- changed\n')
        with self.assertRaisesRegex(history.Stop, 'INPUT_SHA_DIFFERS'):
            self.reconcile()
        self.assertFalse((self.root/'review').exists())

    def test_missing_or_duplicate_ddl_cannot_look_like_empty_table(self):
        for kind in ('missing', 'duplicate', 'column'):
            with self.subTest(kind=kind):
                dump(self.target, [row()])
                text = self.target.read_text()
                if kind == 'missing':text = text[text.index('INSERT INTO '):]
                elif kind == 'duplicate':text += text[:text.index('INSERT INTO ')]
                else:text = text.replace('  `id` varchar(200) NULL,', '  `id` varchar(200) NULL,\n  `id` varchar(200) NULL,')
                self.target.write_text(text)
                with self.assertRaises(history.Stop):self.reconcile()

    def test_incomplete_insert_header_is_rejected_even_with_complete_ddl(self):
        text = self.target.read_text().replace(', `E_FACT`) VALUES', ') VALUES')
        self.target.write_text(text)
        with self.assertRaisesRegex(history.Stop, 'INSERT_COVERAGE_INCOMPLETE'):
            self.reconcile()

    def test_duplicate_insert_columns_and_unknown_source_column_are_rejected(self):
        self.target.write_text(self.target.read_text().replace('`id`, `factura_relacionada`', '`id`, `id`'))
        with self.assertRaisesRegex(history.Stop, 'DUPLICATE_INSERT_COLUMN'):self.reconcile()
        dump(self.target, [row()])
        original = row(); original['unknown_original'] = "'private'"
        dump(self.original, [original], fields=[*history.material.INVOICE_COLUMNS, 'unknown_original']); self.pin_original()
        with self.assertRaisesRegex(history.Stop, 'ORIGINAL_COLUMN_SET_CHANGED'):self.reconcile()

    def test_input_changed_during_read_leaves_no_report(self):
        original_index = history._index
        def changing(path, *args, **kwargs):
            result = original_index(path, *args, **kwargs)
            if kwargs['original']:
                path.write_text(path.read_text() + '-- mutation during read\n')
            return result
        with patch.object(history, '_index', side_effect=changing), self.assertRaisesRegex(history.Stop, 'INPUT_CHANGED_DURING_RUN'):
            self.reconcile()
        self.assertFalse((self.root/'review').exists())

    def test_implementation_drift_leaves_no_report(self):
        pinned = history._implementation(); changed = dict(pinned); changed['private_io.py'] = '0' * 64
        with patch.object(history, '_implementation', side_effect=[pinned, changed]), self.assertRaisesRegex(history.Stop, 'IMPLEMENTATION_CHANGED'):
            self.reconcile()
        self.assertFalse((self.root/'review').exists())

    def test_symlinks_hardlinks_and_existing_output_are_rejected(self):
        link = self.root/'linked.sql';link.symlink_to(self.target)
        with self.assertRaisesRegex(history.Stop, 'SYMLINK'):
            history.reconcile(self.original, link, history.source.sha256(self.target), self.root/'review')
        hard = self.root/'hard.sql';os.link(self.original, hard)
        with self.assertRaisesRegex(history.Stop, 'MUST_BE_DISTINCT'):
            history.reconcile(self.original, hard, history.source.sha256(hard), self.root/'review')
        out = self.root/'review';out.mkdir();(out/'keep').write_text('keep')
        with self.assertRaisesRegex(history.Stop, 'OUTPUT_MUST_BE_NEW'):self.reconcile()
        self.assertEqual((out/'keep').read_text(), 'keep')

    def test_repository_output_and_row_limit_are_rejected(self):
        with self.assertRaises(private_io_error()):
            history.reconcile(self.original, self.target, history.source.sha256(self.target), history.HERE/'not-a-private-output')
        dump(self.original, [row('1'), row('2')]);self.pin_original()
        with patch.object(history, 'MAX_ROWS', 1), self.assertRaisesRegex(history.Stop, 'ROW_LIMIT'):
            self.reconcile()

    def test_readonly_owner_policy_cannot_be_silently_changed(self):
        transforms = json.loads(history.TRANSFORMATIONS.read_text())
        for rule in transforms['source_table_rules']:
            if rule.get('source') == 'gestio.factures':rule['automatic_data_write'] = True
        path = self.root/'changed-policy.json';path.write_text(json.dumps(transforms))
        with patch.object(history, 'TRANSFORMATIONS', path), self.assertRaisesRegex(history.Stop, 'OWNER_BOUNDARY'):
            self.reconcile()

    def test_private_case_file_tamper_before_receipt_is_rejected(self):
        dump(self.target, [row(observacions="'private changed value'")])
        write = history.private_io.write
        def tamper(path, text):
            result = write(path, text)
            if path.name == history.CASE_FILE:path.write_bytes(path.read_bytes() + b'{}\n')
            return result
        with patch.object(history.private_io, 'write', side_effect=tamper), self.assertRaisesRegex(history.Stop, 'PRIVATE_CASE_FILE_CHANGED'):
            self.reconcile()
        self.assertFalse((self.root/'review'/history.REPORT_FILE).exists())

    def test_case_file_changed_during_receipt_write_withdraws_only_own_receipt(self):
        dump(self.target, [row(observacions="'private changed value'")])
        write = history.private_io.write
        def tamper(path, text):
            result = write(path, text)
            if path.name == history.REPORT_FILE:
                data = path.parent/history.CASE_FILE
                data.write_bytes(data.read_bytes() + b'{}\n')
            return result
        with patch.object(history.private_io, 'write', side_effect=tamper), self.assertRaisesRegex(history.Stop, 'PRIVATE_CASE_FILE_CHANGED'):
            self.reconcile()
        self.assertFalse((self.root/'review'/history.REPORT_FILE).exists())
        self.assertTrue((self.root/'review'/history.CASE_FILE).exists())

    def test_private_case_symlink_is_rejected_without_touching_other_file(self):
        other = self.root/'other.jsonl';other.write_text('untouched')
        write = history.private_io.write
        def replace(path, text):
            result = write(path, text)
            if path.name == history.CASE_FILE:
                path.unlink();path.symlink_to(other)
            return result
        with patch.object(history.private_io, 'write', side_effect=replace), self.assertRaisesRegex(history.Stop, 'PRIVATE_CASE_FILE_UNSAFE'):
            self.reconcile()
        self.assertEqual(other.read_text(), 'untouched')
        self.assertFalse((self.root/'review'/history.REPORT_FILE).exists())

    def test_replaced_output_directory_is_rejected(self):
        write = history.private_io.write
        def replace(path, text):
            result = write(path, text)
            if path.name == history.CASE_FILE:
                path.parent.rename(self.root/'retained')
                path.parent.mkdir(mode=0o700)
            return result
        with patch.object(history.private_io, 'write', side_effect=replace), self.assertRaisesRegex(history.Stop, 'OUTPUT_DIRECTORY_CHANGED'):
            self.reconcile()
        self.assertFalse((self.root/'review'/history.REPORT_FILE).exists())

    def test_private_case_limit_refuses_incomplete_dossier_without_truncation(self):
        dump(self.target, [row(observacions="'private changed value'")])
        with patch.object(history, 'MAX_PRIVATE_CASE_BYTES', 1), self.assertRaisesRegex(history.Stop, 'PRIVATE_CASE_FILE_LIMIT_EXCEEDED'):
            self.reconcile()
        self.assertFalse((self.root/'review').exists())

    def test_private_jsonl_retains_literals_with_escaped_newline_and_unicode_separator(self):
        value = "'synthetic\u2028line\\nnext'"
        dump(self.target, [row(observacions=value)])
        r = self.reconcile()
        data = (self.root/'review'/history.CASE_FILE).read_bytes()
        self.assertEqual(data.count(b'\n'), 1)
        case = json.loads(data)
        self.assertEqual(case['differing_fields']['observacions']['target_literal'], value)
        self.assertEqual(r['private_review_jsonl']['records'], 1)

    def test_tampered_aggregate_gates_are_rejected_and_receipt_withdrawn(self):
        write = history.private_io.write
        def tamper(path, text):
            result = write(path, text)
            if path.name == history.REPORT_FILE:
                saved = json.loads(path.read_text());saved['application_allowed'] = True
                saved['private_review_jsonl']['sha256'] = 'f' * 64
                path.write_text(json.dumps(saved))
            return result
        with patch.object(history.private_io, 'write', side_effect=tamper), self.assertRaisesRegex(history.Stop, 'AGGREGATE_FILE_CHANGED'):
            self.reconcile()
        self.assertFalse((self.root/'review'/history.REPORT_FILE).exists())
        self.assertTrue((self.root/'review'/history.CASE_FILE).exists())

    def test_unsafe_aggregate_permissions_are_rejected(self):
        write = history.private_io.write
        def tamper(path, text):
            result = write(path, text)
            if path.name == history.REPORT_FILE:path.chmod(0o644)
            return result
        with patch.object(history.private_io, 'write', side_effect=tamper), self.assertRaisesRegex(history.Stop, 'AGGREGATE_FILE_UNSAFE'):
            self.reconcile()
        self.assertFalse((self.root/'review'/history.REPORT_FILE).exists())

    def test_new_output_directories_reproduce_identical_aggregate_and_private_cases(self):
        dump(self.target, [row(observacions="'private changed value'")])
        self.reconcile('first');self.reconcile('second')
        for name in (history.CASE_FILE, history.REPORT_FILE):
            self.assertEqual((self.root/'first'/name).read_bytes(), (self.root/'second'/name).read_bytes())

    def test_preoccupied_aggregate_is_never_overwritten_or_deleted(self):
        write = history.private_io.write
        def occupy(path, text):
            if path.name == history.REPORT_FILE:
                path.write_text('OTHER_RECEIPT_NOT_CREATED_BY_THIS_WRITER')
                path.chmod(0o600)
            return write(path, text)
        with patch.object(history.private_io, 'write', side_effect=occupy), self.assertRaises(FileExistsError):
            self.reconcile()
        self.assertEqual((self.root/'review'/history.REPORT_FILE).read_text(),
                         'OTHER_RECEIPT_NOT_CREATED_BY_THIS_WRITER')


class AdministrativeArchiveAlias(unittest.TestCase):
    pin_original = AdministrativeHistory.pin_original

    def setUp(self):
        AdministrativeHistory.setUp(self)
        dump(self.original, [row(num=sql_string('A2020/1'))])
        self.pin_original()
        dump(self.target, [row(num=sql_string('D2020/1'))])
        self.sif = self.root/'sif.sql'
        self.tables = alias_snapshot_rows()

    def review(self, name='review', *, tables=None, path=None):
        if path is None:
            write_alias_snapshot(self.sif, self.tables if tables is None else tables)
            path = self.sif
        return history.reconcile(self.original, self.target, history.source.sha256(self.target),
            self.root/name, sif_snapshot_path=path, expected_sif_sha256=history.source.sha256(path))

    def test_exact_two_event_proof_explains_alias_without_changing_raw_comparison_or_approvals(self):
        with patch.object(history.material, 'prepare', side_effect=AssertionError('no importer')):
            result = self.review()
        self.assertEqual(result['totals']['divergent_rows'], 1)
        self.assertEqual(result['totals']['matching_rows'], 0)
        proof = result['archive_alias_explanations']
        self.assertEqual(proof['explained_archive_alias_rows'], 1)
        self.assertEqual(proof['remaining_unexplained_divergent_rows'], 0)
        self.assertFalse(proof['fiscal_or_material_approval_granted'])
        self.assertFalse(proof['live_immutable_audit_verified'])
        self.assertFalse(proof['data_write_or_import_authorized'])
        self.assertTrue(result['review_required'])
        self.assertFalse(result['all_original_literals_match'])
        self.assertFalse(result['raw_literal_one_to_one_mirror'])
        self.assertFalse(result['fiscal_import_authorized'])
        self.assertNotIn('A2020/1', json.dumps(result))
        self.assertNotIn('D2020/1', json.dumps(result))
        self.assertNotIn(ALIAS_UUID, json.dumps(result))
        cases = [json.loads(x)for x in (self.root/'review'/history.CASE_FILE).read_text().splitlines()]
        self.assertEqual(cases[0]['review_kind'], 'SAME_ID_LITERAL_DIFFERENCE_REVIEW')
        self.assertEqual(set(cases[0]['differing_fields']), {'num'})
        self.assertEqual(cases[0]['snapshot_alias_explanation']['classification'], history.ARCHIVE_CLASSIFICATION)
        self.assertEqual(result['private_review_jsonl']['sha256'], history.source.sha256(self.root/'review'/history.CASE_FILE))

    def test_alias_proof_rejects_unknown_missing_late_or_changed_SIF_sql_modes(self):
        for i, kind in enumerate(('unsupported', 'missing', 'late', 'changed')):
            write_alias_snapshot(self.sif, self.tables)
            raw = self.sif.read_text()
            if kind == 'unsupported':
                raw = raw.replace('NO_AUTO_VALUE_ON_ZERO', 'NO_BACKSLASH_ESCAPES')
            elif kind == 'missing':
                raw = raw.split('\n', 1)[1]
            elif kind == 'late':
                mode, raw = raw.split('\n', 1)
                raw += mode + '\n'
            else:
                raw += 'SET SQL_MODE="NO_BACKSLASH_ESCAPES";\n'
            self.sif.write_text(raw)
            with self.subTest(kind=kind), self.assertRaisesRegex(history.Stop, 'ADMIN_ALIAS_SQL_MODE'):
                self.review('SIF-mode-'+str(i), path=self.sif)
            self.assertFalse((self.root/('SIF-mode-'+str(i))/history.REPORT_FILE).exists())

    def test_alias_proof_qualifies_both_GESTIO_modes_before_decoding_numbers(self):
        original, target = self.original.read_text(), self.target.read_text()
        for i, side in enumerate(('original', 'target')):
            for j, kind in enumerate(('unsupported', 'missing')):
                self.original.write_text(original);self.target.write_text(target)
                path = self.original if side == 'original' else self.target
                raw = path.read_text()
                path.write_text(raw.replace('NO_AUTO_VALUE_ON_ZERO', 'NO_BACKSLASH_ESCAPES')
                                if kind == 'unsupported' else raw.split('\n', 1)[1])
                self.pin_original()
                name = 'GESTIO-mode-'+str(i)+'-'+str(j)
                with self.subTest(side=side, kind=kind), self.assertRaisesRegex(history.Stop, 'ADMIN_ALIAS_SQL_MODE'):
                    self.review(name)
                self.assertFalse((self.root/name/history.REPORT_FILE).exists())

    def test_supported_export_mode_preserves_escaped_alias_numbers_exactly(self):
        before, after = r'A\q', r'D\q'
        dump(self.original, [row(num=sql_string(before))]);self.pin_original()
        dump(self.target, [row(num=sql_string(after))])
        self.tables['factura'][0]['NUM_VISIBLE'] = after
        for table, column in (('operational_event', 'AFTER_SNAPSHOT_JSON'), ('sif_audit_event', 'CHANGESET_JSON')):
            payload = json.loads(self.tables[table][0][column])
            payload['num_visible'] = after
            payload['legacy_source']['original_number'] = before
            self.tables[table][0][column] = json.dumps(payload)
        result = self.review()
        self.assertEqual(result['archive_alias_explanations']['explained_archive_alias_rows'], 1)
        self.assertEqual(result['totals']['divergent_rows'], 1)
        self.assertFalse(result['fiscal_import_authorized'])

    def test_number_match_without_both_successful_events_is_never_an_explanation(self):
        for table in ('operational_event', 'sif_audit_event', 'fact_rels', 'factura'):
            with self.subTest(table=table):
                tables = copy.deepcopy(self.tables);tables[table] = []
                result = self.review('missing-'+table, tables=tables)
                self.assertEqual(result['archive_alias_explanations']['explained_archive_alias_rows'], 0)
                self.assertEqual(result['archive_alias_explanations']['remaining_unexplained_divergent_rows'], 1)

    def test_status_source_identity_decision_and_each_number_are_exact_not_heuristic(self):
        changes = [
            ('fact_rels', 'SOURCE_ID', Decimal('1.5')),
            ('fact_rels', 'SOURCE_ID', Decimal(0)),
            ('fact_rels', 'SOURCE_ID', Decimal(-1)),
            ('fact_rels', 'SOURCE_ID', None),
            ('operational_event', 'STATUS', 'FAILED'),
            ('operational_event', 'OPERATION_TYPE', 'IMPORT_HISTORICAL_ALIAS'),
            ('operational_event', 'SOURCE_ID', '2'),
            ('operational_event', 'SOURCE_TYPE', 'FACTURA'),
            ('sif_audit_event', 'RESULT', 'FAILED'),
            ('sif_audit_event', 'RESOURCE_TYPE', 'PAYMENT'),
            ('sif_audit_event', 'REASON_CODE', 'UNREVIEWED_ALIAS'),
            ('factura', 'SOURCE_CHANNEL', 'WEB'),
            ('factura', 'ESTAT_FACTURA', 'ISSUED'),
            ('factura', 'ESTAT_AEAT', 'PENDING'),
            ('factura', 'NUM_VISIBLE', 'D2020/2'),
        ]
        for i, (table, column, value) in enumerate(changes):
            with self.subTest(table=table, column=column):
                tables = copy.deepcopy(self.tables);tables[table][0][column] = value
                self.assertEqual(self.review('identity-'+str(i), tables=tables)
                    ['archive_alias_explanations']['explained_archive_alias_rows'], 0)
        for i, (field, value) in enumerate((('decision', 'OTHER'), ('uuid_factura', 'other'),
                                           ('num_visible', 'D2020/2'), ('archive_namespace', 'A'),
                                           ('original_number', 'A2020/2'))):
            tables = copy.deepcopy(self.tables)
            for table, column in (('operational_event', 'AFTER_SNAPSHOT_JSON'), ('sif_audit_event', 'CHANGESET_JSON')):
                payload = json.loads(tables[table][0][column])
                if field == 'original_number':payload['legacy_source'][field] = value
                else:payload[field] = value
                tables[table][0][column] = json.dumps(payload)
            with self.subTest(field=field):
                self.assertEqual(self.review('payload-'+str(i), tables=tables)
                    ['archive_alias_explanations']['explained_archive_alias_rows'], 0)

    def test_duplicate_relations_invoices_events_and_case_variants_are_not_deduplicated(self):
        for table in self.tables:
            with self.subTest(table=table):
                tables = copy.deepcopy(self.tables);tables[table].append(copy.deepcopy(tables[table][0]))
                self.assertEqual(self.review('duplicate-'+table, tables=tables)
                    ['archive_alias_explanations']['explained_archive_alias_rows'], 0)
        tables = copy.deepcopy(self.tables)
        other = dict(tables['fact_rels'][0]);other['SOURCE_ID'] = '2';tables['fact_rels'].append(other)
        self.assertEqual(self.review('reverse-origin', tables=tables)['archive_alias_explanations']['explained_archive_alias_rows'], 0)
        for i, (table, column, value) in enumerate((
                ('fact_rels', 'SOURCE_ID', '1 '), ('fact_rels', 'SOURCE_TYPE', 'historic_web_factures'),
                ('fact_rels', 'UUID_FACTURA', ALIAS_UUID.upper().replace('11111111', 'AAAAAAAA')),
                ('operational_event', 'UUID_FACTURA', ALIAS_UUID+' '))):
            tables = copy.deepcopy(self.tables);tables[table][0][column] = value
            self.assertEqual(self.review('literal-'+str(i), tables=tables)
                ['archive_alias_explanations']['explained_archive_alias_rows'], 0)

    def test_conflicting_json_duplicate_keys_invalid_json_and_nonfinite_numbers_are_not_evidence(self):
        for i, raw in enumerate(('{"decision":"OTHER","decision":"'+history.ARCHIVE_DECISION+'"}',
                                  '{invalid}', '{"amount":NaN}', '[]')):
            tables = copy.deepcopy(self.tables)
            tables['operational_event'][0]['AFTER_SNAPSHOT_JSON'] = raw
            tables['sif_audit_event'][0]['CHANGESET_JSON'] = raw
            self.assertEqual(self.review('json-'+str(i), tables=tables)
                ['archive_alias_explanations']['explained_archive_alias_rows'], 0)
        tables = copy.deepcopy(self.tables)
        payload = json.loads(tables['sif_audit_event'][0]['CHANGESET_JSON']);payload['technical_ordinal'] = True
        tables['sif_audit_event'][0]['CHANGESET_JSON'] = json.dumps(payload)
        self.assertEqual(self.review('conflicting', tables=tables)['archive_alias_explanations']['explained_archive_alias_rows'], 0)

    def test_any_other_changed_original_field_stays_unexplained_even_with_valid_archive_events(self):
        dump(self.target, [row(num=sql_string('D2020/1'), **{'import': '26.00'})])
        result = self.review()
        self.assertEqual(result['totals']['divergent_rows'], 1)
        self.assertEqual(result['archive_alias_explanations']['eligible_num_only_rows'], 0)
        self.assertEqual(result['archive_alias_explanations']['explained_archive_alias_rows'], 0)
        self.assertEqual(result['archive_alias_explanations']['remaining_unexplained_divergent_rows'], 1)

    def test_optional_SIF_arguments_require_explicit_hash_and_distinct_existing_input(self):
        write_alias_snapshot(self.sif, self.tables)
        for i, kwargs in enumerate(({'sif_snapshot_path': self.sif},
                                    {'expected_sif_sha256': history.source.sha256(self.sif)},
                                    {'sif_snapshot_path': self.sif, 'expected_sif_sha256': 'f'*64},
                                    {'sif_snapshot_path': self.target, 'expected_sif_sha256': history.source.sha256(self.target)})):
            with self.subTest(kwargs=list(kwargs)), self.assertRaises(history.Stop):
                history.reconcile(self.original, self.target, history.source.sha256(self.target),
                    self.root/('bad-'+str(i)), **kwargs)

    def test_missing_or_duplicate_SIF_ddl_and_incomplete_headers_cannot_look_like_no_events(self):
        for i, change in enumerate(('missing-column', 'duplicate-table', 'missing-table', 'missing-header-column')):
            write_alias_snapshot(self.sif, self.tables,
                omit_column=('sif_audit_event', 'REASON_CODE') if change=='missing-column' else None)
            raw = self.sif.read_text()
            if change=='duplicate-table':raw += raw[raw.index('CREATE TABLE `sif_audit_event`'):]
            elif change=='missing-table':raw = raw[:raw.index('CREATE TABLE `sif_audit_event`')]
            elif change=='missing-header-column':raw = raw.replace(', `CHANGESET_JSON`) VALUES', ') VALUES')
            self.sif.write_text(raw)
            with self.subTest(change=change), self.assertRaises((history.Stop, history.source.Stop)):
                self.review('coverage-'+str(i), path=self.sif)
            self.assertFalse((self.root/('coverage-'+str(i))/history.REPORT_FILE).exists())

    def test_single_SQL_zip_is_supported_without_extracting_and_multiple_members_are_rejected(self):
        write_alias_snapshot(self.sif, self.tables)
        archive = self.root/'sif.zip'
        with zipfile.ZipFile(archive, 'w')as z:z.writestr('nested/synthetic.sql', self.sif.read_bytes())
        self.assertEqual(self.review('zip', path=archive)['archive_alias_explanations']['explained_archive_alias_rows'], 1)
        with zipfile.ZipFile(archive, 'a')as z:z.writestr('second.sql', '-- synthetic\n')
        with self.assertRaises(ValueError):self.review('multi', path=archive)

    def test_SIF_input_mutation_during_explanation_leaves_no_completed_report(self):
        write_alias_snapshot(self.sif, self.tables)
        original = history._archive_alias_explanations
        def changed(*args, **kwargs):
            result = original(*args, **kwargs)
            self.sif.write_text(self.sif.read_text()+'-- changed\n')
            return result
        with patch.object(history, '_archive_alias_explanations', side_effect=changed), \
                self.assertRaisesRegex(history.Stop, 'INPUT_CHANGED_DURING_RUN'):
            self.review(path=self.sif)
        self.assertFalse((self.root/'review'/history.REPORT_FILE).exists())


def private_io_error():
    return history.private_io.PrivatePathError


if __name__ == '__main__':
    unittest.main()
