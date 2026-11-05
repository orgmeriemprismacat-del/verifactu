"""Private lineage projection preserves source rows; no DB or owner consumer."""
from contextlib import contextmanager
import csv
import hashlib
import json
import os
from pathlib import Path
import stat
import tempfile
import unittest
from unittest.mock import patch
import zipfile

import prepare_uc011_existing_lineage_projection as projection


FIELDS = ('UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA', 'MODE_RECTIFICACIO', 'MOTIU')
CHILD = '22222222-3333-4444-5555-666666666666'
PARENT_A = '11111111-2222-3333-4444-555555555555'
PARENT_B = '33333333-4444-5555-6666-777777777777'
PRIVATE_NOTE = 'PRIVATE_SYNTHETIC_REASON_DO_NOT_PUBLISH'


def raw_row(parent=PARENT_A, mode="'DIFERENCIES'", note=None):
    return ["'" + CHILD + "'", "'" + parent + "'", mode,
            "'" + PRIVATE_NOTE + "'" if note is None else note]


def sql_text(rows, *, create=True, create_fields=FIELDS, insert_fields=FIELDS):
    text = ''
    if create:
        columns = ',\n'.join('  `' + name + '` varchar(255) DEFAULT NULL' for name in create_fields)
        text += 'CREATE TABLE `factura_rectificacio` (\n' + columns + '\n) ENGINE=InnoDB;\n'
    if rows:
        text += 'INSERT INTO `factura_rectificacio` (' + ', '.join('`' + name + '`' for name in insert_fields) + ') VALUES\n'
        text += '\n'.join('(' + ', '.join(row) + (');' if index == len(rows) - 1 else '),')
                          for index, row in enumerate(rows)) + '\n'
    return text


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


@contextmanager
def fixture(rows=None, text=None, *, archive=False, alternate=False):
    with tempfile.TemporaryDirectory(prefix='prisma-lineage-projection-test-') as folder:
        root = Path(folder)
        plain = root / 'sif.sql'
        plain.write_text(sql_text([raw_row()] if rows is None else rows) if text is None else text)
        source = plain
        if archive:
            source = root / 'sif.zip'
            with zipfile.ZipFile(source, 'w') as output:
                output.write(plain, 'nested/sif.sql')
        record = {'filename': source.name, 'sha256': sha(source)}
        if alternate:
            record = {'filename': 'unavailable-original.zip', 'sha256': 'a' * 64,
                      'accepted_alternatives': [record]}
        pins = root / 'pins.json'
        pins.write_text(json.dumps({'sources': {'sif_dev': record}}))
        with patch.object(projection, 'PINS', pins):
            yield root, source, root / 'private-output'


def csv_rows(output):
    with (output / 'sif-rectifications.csv').open(newline='') as stream:
        reader = csv.DictReader(stream)
        return reader.fieldnames, list(reader)


def literal_rows(output):
    return [json.loads(line) for line in (output / 'source-literals.jsonl').read_text().splitlines()]


class ExistingLineageProjectionTests(unittest.TestCase):
    def test_exact_four_field_projection_is_private_and_not_consumer_approval(self):
        with fixture() as (_, source, output):
            report = projection.prepare(source, output)
            fields, rows = csv_rows(output)
            self.assertEqual(fields, list(FIELDS))
            self.assertEqual(rows[0]['UUID_FACTURA_RECTIFICATIVA'], CHILD)
            self.assertEqual(rows[0]['MOTIU'], PRIVATE_NOTE)
            self.assertEqual(report['row_counts']['source_rows'], 1)
            self.assertEqual(report['row_counts']['csv_rows'], 1)
            self.assertEqual(report['row_counts']['lossless_rows'], 1)
            for name in ('ready_for_import', 'application_allowed', 'owner_code_invoked',
                         'selected_consumer_supports_third_csv', 'consumer_selected_for_this_handoff'):
                self.assertIs(report[name], False)
            text = (output / 'manifest.json').read_text()
            self.assertNotIn(PRIVATE_NOTE, text)
            self.assertNotIn(CHILD, text)
            self.assertNotIn(PARENT_A, text)
            self.assertEqual(stat.S_IMODE(output.stat().st_mode), 0o700)
            for path in output.iterdir():
                self.assertEqual(stat.S_IMODE(path.stat().st_mode), 0o600)

    def test_unneeded_source_fields_are_not_exported(self):
        fields = FIELDS + ('BILLING_NIF',)
        text = sql_text([raw_row() + ["'UNNEEDED_SECRET'"]], create_fields=fields, insert_fields=fields)
        with fixture(text=text) as (_, source, output):
            projection.prepare(source, output)
            self.assertEqual(csv_rows(output)[0], list(FIELDS))
            self.assertEqual(set(literal_rows(output)[0]['source_sql_literals']), set(FIELDS))
            self.assertNotIn('UNNEEDED_SECRET', ''.join(path.read_text() for path in output.iterdir()))

    def test_null_empty_case_spaces_and_escaped_reason_remain_distinct_in_source(self):
        rows = [raw_row(mode='NULL', note='NULL'), raw_row(mode="''", note="''"),
                raw_row(mode="' diferencies '", note="'first\\nsecond, O\\'Brien'")]
        with fixture(rows=rows) as (_, source, output):
            report = projection.prepare(source, output)
            raw = literal_rows(output)
            self.assertEqual([row['source_ordinal'] for row in raw], [1, 2, 3])
            self.assertEqual(raw[0]['source_sql_literals']['MODE_RECTIFICACIO'], 'NULL')
            self.assertEqual(raw[1]['source_sql_literals']['MODE_RECTIFICACIO'], "''")
            self.assertEqual(raw[2]['source_sql_literals']['MODE_RECTIFICACIO'], "' diferencies '")
            self.assertEqual(raw[2]['source_sql_literals']['MOTIU'], rows[2][3])
            projected = csv_rows(output)[1]
            self.assertEqual(projected[0]['MOTIU'], '')
            self.assertEqual(projected[1]['MOTIU'], '')
            self.assertEqual(projected[2]['MODE_RECTIFICACIO'], ' diferencies ')
            self.assertEqual(projected[2]['MOTIU'], "first\nsecond, O'Brien")
            self.assertEqual(report['null_counts']['MODE_RECTIFICACIO'], 1)
            self.assertEqual(report['empty_string_counts']['MODE_RECTIFICACIO'], 1)
            self.assertIn('NULL_OR_EMPTY_MODE_OR_REASON_PRESERVED_REVIEW', report['review_codes'])

    def test_multiple_originals_and_exact_duplicates_are_preserved_without_rebinding(self):
        rows = [raw_row(), raw_row(PARENT_B), raw_row()]
        with fixture(rows=rows) as (_, source, output):
            report = projection.prepare(source, output)
            projected = csv_rows(output)[1]
            self.assertEqual(len(projected), 3)
            self.assertEqual([row['UUID_FACTURA_RECTIFICADA'] for row in projected], [PARENT_A, PARENT_B, PARENT_A])
            self.assertEqual([row['source_sql_literals'] for row in literal_rows(output)],
                             [dict(zip(FIELDS, row)) for row in rows])
            self.assertEqual(report['row_counts']['source_rows'], 3)
            self.assertEqual(report['row_counts']['repeated_child_uuid_groups'], 1)
            self.assertEqual(report['row_counts']['duplicate_child_parent_pair_extra_rows'], 1)
            self.assertEqual(report['row_counts']['duplicate_exact_extra_rows'], 1)
            self.assertIn('REPEATED_CHILD_UUID_ALL_RELATIONS_PRESERVED_REVIEW', report['review_codes'])
            self.assertIn('DUPLICATE_OR_DIVERGENT_RELATION_PAIR_PRESERVED_REVIEW', report['review_codes'])
            self.assertFalse(report['ready_for_import'])

    def test_zip_and_plain_sql_deliveries_need_explicit_pins_and_extract_no_files(self):
        expected = None
        for archive in (False, True):
            with self.subTest(archive=archive), fixture(archive=archive, alternate=True) as (root, source, output):
                before = set(root.iterdir())
                report = projection.prepare(source, output)
                payload = (output / 'sif-rectifications.csv').read_bytes()
                if expected is None:
                    expected = payload
                else:
                    self.assertEqual(payload, expected)
                self.assertEqual(set(root.iterdir()), before | {output})
                self.assertFalse(report['application_allowed'])

    def test_created_empty_table_is_zero_rows_without_invented_data(self):
        with fixture(rows=[]) as (_, source, output):
            report = projection.prepare(source, output)
            self.assertEqual(csv_rows(output)[1], [])
            self.assertEqual(literal_rows(output), [])
            self.assertEqual(report['row_counts']['source_rows'], 0)
            self.assertFalse(report['ready_for_import'])

    def test_row_limit_stops_without_truncating_or_publishing_output(self):
        with fixture(rows=[raw_row(), raw_row(PARENT_B)]) as (_, source, output):
            with patch.object(projection, 'MAX_ROWS', 1):
                with self.assertRaises(Exception):
                    projection.prepare(source, output)
            self.assertFalse(output.exists())

    def test_csv_header_alone_respects_byte_limit_for_empty_table(self):
        with fixture(rows=[]) as (_, source, output):
            with patch.object(projection, 'MAX_BYTES', 1):
                with self.assertRaises(Exception):
                    projection.prepare(source, output)
            self.assertFalse(output.exists())

    def test_multi_sql_archive_is_rejected_even_with_known_container_hash(self):
        with fixture(archive=True) as (_, source, output):
            with zipfile.ZipFile(source, 'a') as archive:
                archive.writestr('another.sql', sql_text([raw_row()]))
            pins = json.loads(projection.PINS.read_text())
            pins['sources']['sif_dev']['sha256'] = sha(source)
            projection.PINS.write_text(json.dumps(pins))
            with self.assertRaises(Exception):
                projection.prepare(source, output)
            self.assertFalse(output.exists())

    def test_missing_create_or_source_field_blocks_before_output(self):
        inputs = [sql_text([raw_row()], create=False),
                  sql_text([raw_row()], create_fields=FIELDS[:-1]),
                  sql_text([raw_row()[:-1]], insert_fields=FIELDS[:-1])]
        for text in inputs:
            with self.subTest(kind=text[:40]), fixture(text=text) as (_, source, output):
                with self.assertRaises(Exception):
                    projection.prepare(source, output)
                self.assertFalse(output.exists())

    def test_duplicate_create_is_not_silently_adopted(self):
        with fixture(text=sql_text([]) + sql_text([raw_row()])) as (_, source, output):
            with self.assertRaises(Exception):
                projection.prepare(source, output)
            self.assertFalse(output.exists())

    def test_unsupported_or_unterminated_insert_is_not_reported_as_empty_table(self):
        base = sql_text([])
        inputs = [base + "INSERT INTO `factura_rectificacio` (`MOTIU`) VALUES ('inline');\n",
                  base + 'INSERT INTO `factura_rectificacio` (' + ','.join('`'+f+'`' for f in FIELDS) + ') VALUES\n' +
                  '(' + ','.join(raw_row()) + '),\n',
                  sql_text([raw_row(note='NOW()')])]
        for text in inputs:
            with self.subTest(tail=text[-40:]), fixture(text=text) as (_, source, output):
                with self.assertRaises(Exception):
                    projection.prepare(source, output)
                self.assertFalse((output / 'manifest.json').exists())

    def test_unknown_source_pin_fails_before_private_output(self):
        with fixture() as (_, source, output):
            source.write_bytes(source.read_bytes() + b'\n-- source changed\n')
            with self.assertRaises(Exception):
                projection.prepare(source, output)
            self.assertFalse(output.exists())

    def test_symlinks_and_repository_paths_are_rejected(self):
        with fixture() as (root, source, output):
            alias = root / 'alias.sql'
            alias.symlink_to(source)
            with self.assertRaises(Exception):
                projection.prepare(alias, output)
            alias_dir = root / 'parent-alias'
            alias_dir.symlink_to(root, target_is_directory=True)
            with self.assertRaises(Exception):
                projection.prepare(alias_dir / source.name, output)
            repo = Path(__file__).resolve().parents[3]
            with self.assertRaises(Exception):
                projection.prepare(source, repo / 'private-lineage-test-forbidden')
            redirected = root / 'redirected'
            redirected.mkdir()
            output.symlink_to(redirected, target_is_directory=True)
            with self.assertRaises(Exception):
                projection.prepare(source, output)
            self.assertEqual(list(redirected.iterdir()), [])

    def test_repeat_does_not_overwrite_or_adopt_existing_output(self):
        with fixture() as (_, source, output):
            projection.prepare(source, output)
            before = {path.name: (path.read_bytes(), path.stat().st_mtime_ns) for path in output.iterdir()}
            with self.assertRaises(Exception):
                projection.prepare(source, output)
            self.assertEqual(before, {path.name: (path.read_bytes(), path.stat().st_mtime_ns) for path in output.iterdir()})

    def test_concurrent_source_change_never_publishes_final_manifest(self):
        with fixture() as (_, source, output):
            original = projection.source.stream_dump_rows
            def changed(*args, **kwargs):
                for item in original(*args, **kwargs):
                    source.write_bytes(source.read_bytes() + b'\n-- concurrent source change\n')
                    yield item
            with patch.object(projection.source, 'stream_dump_rows', changed):
                with self.assertRaises(Exception):
                    projection.prepare(source, output)
            self.assertFalse((output / 'manifest.json').exists())

    def test_implementation_drift_blocks_publication(self):
        with fixture() as (_, source, output):
            original = projection.implementation_hashes
            calls = []
            def changed():
                result = original().copy()
                calls.append(True)
                if len(calls) > 1:
                    result[next(iter(result))] = '0' * 64
                return result
            with patch.object(projection, 'implementation_hashes', changed):
                with self.assertRaises(Exception):
                    projection.prepare(source, output)
            self.assertGreater(len(calls), 1)
            self.assertFalse((output / 'manifest.json').exists())

    def test_output_directory_swap_cannot_redirect_writes(self):
        with fixture() as (root, source, output):
            moved = root / 'moved-output'
            redirected = root / 'redirected-output'
            redirected.mkdir()
            original = os.open
            triggered = []
            def swapped(path, *args, **kwargs):
                if path == 'sif-rectifications.csv':
                    triggered.append(True)
                    output.rename(moved)
                    output.symlink_to(redirected, target_is_directory=True)
                return original(path, *args, **kwargs)
            with patch.object(projection.os, 'open', swapped):
                with self.assertRaises(Exception):
                    projection.prepare(source, output)
            self.assertTrue(triggered)
            self.assertEqual(list(redirected.iterdir()), [])
            self.assertFalse((moved / 'manifest.json').exists())


if __name__ == '__main__':
    unittest.main()
