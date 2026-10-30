"""Complete-export coverage with the existing grammar; no database or real data."""
from pathlib import Path
import tempfile
import unittest
import zipfile

import generate_private_commercial_delta as dump


DDL = 'CREATE TABLE `selected` (\n  `ID` int,\n  `REF` varchar(20)\n);\n'
INSERT = "INSERT INTO `selected` (`ID`, `REF`) VALUES\n(1, '001');\n"


class DumpProjectionGuard(unittest.TestCase):
    def case(self, text):
        root = tempfile.TemporaryDirectory()
        self.addCleanup(root.cleanup)
        path = Path(root.name) / 'snapshot.sql'
        path.write_text(text)
        return path

    def test_complete_export_and_declared_empty_table(self):
        path = self.case(DDL + INSERT)
        result = dump.validate_dump_projection(path, {'selected': ('ID', 'REF')})
        self.assertEqual(result['required_column_coverage'], {'selected': ['ID', 'REF']})
        self.assertEqual(list(dump.checked_dump_rows(path, {'selected'})),
                         [('selected', {'ID': '1', 'REF': "'001'"})])
        path.write_text(DDL)
        self.assertEqual(list(dump.checked_dump_rows(path, {'selected'}, {'selected': ('REF',)})), [])

    def test_undeclared_unselected_insert_is_checked_before_first_selected_row(self):
        path = self.case(DDL + INSERT + "INSERT INTO `ignored_typo` (`ID`) VALUES\n(9);\n")
        with self.assertRaisesRegex(dump.Stop, 'INSERT_TABLE_WITHOUT_DDL'):
            next(dump.checked_dump_rows(path, {'selected'}))

    def test_unselected_values_stay_unparsed_but_headers_must_be_declared(self):
        path = self.case(DDL + INSERT + 'CREATE TABLE `ignored` (\n  `ID` int\n);\n' +
                         'INSERT INTO `ignored` (`ID`) VALUES\n(UNPARSED_PAYLOAD);\n')
        self.assertEqual(len(list(dump.checked_dump_rows(path, {'selected'}))), 1)
        path.write_text(path.read_text().replace('INSERT INTO `ignored` (`ID`)',
                                                'INSERT INTO `ignored` (`SECRET_EXTRA`)'))
        with self.assertRaisesRegex(dump.Stop, 'INSERT_HEADER_DIFFERS_FROM_DDL'):
            list(dump.checked_dump_rows(path, {'selected'}))

    def test_missing_table_column_or_required_insert_column_cannot_be_zero(self):
        cases = ((INSERT, 'DDL_COVERAGE_INCOMPLETE'),
                 (DDL.replace('`REF`', '`RENAMED`') + INSERT, 'DDL_COVERAGE_INCOMPLETE'),
                 (DDL + 'INSERT INTO `selected` (`ID`) VALUES\n(1);\n',
                  'INSERT_COLUMN_COVERAGE_INCOMPLETE'))
        for text, code in cases:
            with self.subTest(code=code), self.assertRaisesRegex(dump.Stop, code):
                list(dump.checked_dump_rows(self.case(text), {'selected'},
                                           {'selected': ('ID', 'REF')}))

    def test_duplicate_columns_and_unsupported_layout_stop_before_filtering(self):
        for header in ('INSERT INTO `selected` (`ID`, `ID`) VALUES',
                       'INSERT INTO `ignored` (`ID`) VALUES (9);'):
            with self.subTest(header=header), self.assertRaises(dump.Stop):
                list(dump.checked_dump_rows(self.case(DDL + header + '\n(1, 2);\n'), set()))

    def test_zip_uses_existing_single_member_contract(self):
        source = self.case(DDL + INSERT)
        archive = source.with_suffix('.zip')
        with zipfile.ZipFile(archive, 'w') as zipped:
            zipped.write(source, 'nested/export.sql')
        self.assertEqual(list(dump.checked_dump_rows(source, {'selected'})),
                         list(dump.checked_dump_rows(archive, {'selected'})))
        with zipfile.ZipFile(archive, 'a') as zipped:
            zipped.writestr('second.sql', DDL)
        with self.assertRaisesRegex(ValueError, 'EXPECTED_SINGLE_SIF_SQL_MEMBER'):
            list(dump.checked_dump_rows(archive, {'selected'}))

    def test_fragment_apis_remain_grammar_only(self):
        path = self.case(INSERT)
        self.assertEqual(len(list(dump.dump_rows(path, {'selected'}))), 1)
        with path.open() as stream:
            self.assertEqual(len(list(dump.stream_dump_rows(stream, {'selected'}))), 1)
        with self.assertRaisesRegex(dump.Stop, 'INSERT_TABLE_WITHOUT_DDL'):
            list(dump.checked_dump_rows(path, {'selected'}))

    def test_temporal_metadata_and_base_types_share_the_projection_pass(self):
        declarations = {'BARE': 'datetime', 'STAMP': 'timestamp(3)', 'DAY': 'date',
                        'SPACED': 'DATETIME ( 6 )', 'TEXT_DATE': 'varchar(40)',
                        'BAD_RANGE': 'datetime(8)', 'BAD_SPACED': 'datetime (8)',
                        'BAD_ARGS': 'timestamp(6,2)', 'BAD_SUFFIX': 'datetime(6)junk'}
        path = self.case('CREATE TABLE `selected` (\n' + ',\n'.join(
            '  `' + name + '` ' + dtype + ' NULL' for name, dtype in declarations.items()) + '\n);\n')
        result = dump.validate_dump_projection(path, {'selected': declarations})
        metadata = result['column_metadata']['selected']
        self.assertEqual(dump.dump_column_types(path), result['column_types'])
        self.assertEqual(result['column_types']['selected']['STAMP'], 'timestamp')
        self.assertEqual(metadata['BARE']['DATETIME_PRECISION'], 0)
        self.assertEqual(metadata['STAMP']['DATETIME_PRECISION'], 3)
        self.assertEqual(metadata['SPACED']['DATETIME_PRECISION'], 6)
        self.assertIsNone(metadata['DAY']['DATETIME_PRECISION'])
        self.assertTrue(metadata['DAY']['TEMPORAL_DECLARATION_VALID'])
        for name in ('TEXT_DATE', 'BAD_RANGE', 'BAD_SPACED', 'BAD_ARGS', 'BAD_SUFFIX'):
            with self.subTest(column=name):
                self.assertIsNone(metadata[name]['DATETIME_PRECISION'])
                self.assertFalse(metadata[name]['TEMPORAL_DECLARATION_VALID'])


if __name__ == '__main__':
    unittest.main()
