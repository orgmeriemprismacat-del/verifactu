"""Native MySQL single-row exports: real readers, synthetic data, no SQL execution."""
from pathlib import Path
import io
import json
import tempfile
import unittest

import export_intra_rbac_snapshot as rbac
import generate_private_commercial_delta as dump
import reconcile_administrative_invoice_history as admin
import verify_uc011_handoff_schema as schema

SAVE_MODE = "/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;\n"
RESTORE_MODE = "/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n"


def native_header(physical='migration_lab_synthetic_intra'):
    return ('-- MySQL dump 10.13  Distrib 8.0.40, for Linux (x86_64)\n'
            '-- Host: localhost    Database: ' + physical + '\n' + SAVE_MODE)


def create(table, fields, primary=()):
    definitions = ['  `' + field + '` ' + dtype for field, dtype in fields]
    if primary:
        definitions.append('  PRIMARY KEY (' + ','.join('`' + field + '`' for field in primary) + ')')
    return ('CREATE TABLE `' + table + '` (\n' + ',\n'.join(definitions) +
            '\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n')


class NativeDumpCompatibility(unittest.TestCase):
    def file(self, root, text):
        path = root / 'native.sql'
        path.write_text(text, encoding='utf8')
        path.chmod(0o600)
        return path

    def test_single_row_complete_inserts_preserve_exact_raw_literals(self):
        sql = ("INSERT INTO `synthetic` (`ID`, `TEXT`, `AMOUNT`) VALUES (1,'Àrea 日本 O\\'Brien\\nkept',10.00);\n"
               "INSERT INTO `synthetic` (`ID`, `TEXT`, `AMOUNT`) VALUES (2,'literal ) VALUES ( text',-2.40);\n")
        rows = list(dump.stream_dump_rows(io.StringIO(sql), {'synthetic'}))
        self.assertEqual(rows[0][1], {'ID': '1', 'TEXT': "'Àrea 日本 O\\'Brien\\nkept'", 'AMOUNT': '10.00'})
        self.assertEqual(rows[1][1]['TEXT'], "'literal ) VALUES ( text'")
        self.assertEqual(rows[1][1]['AMOUNT'], '-2.40')

    def test_phpmyadmin_blocks_and_native_rows_can_share_stream(self):
        sql = ("INSERT INTO `synthetic` (`ID`) VALUES\n(1),\n(2);\n"
               "INSERT INTO `synthetic` (`ID`) VALUES (3);\n")
        self.assertEqual([r['ID'] for _, r in dump.stream_dump_rows(io.StringIO(sql), {'synthetic'})],
                         ['1', '2', '3'])

    def test_malformed_or_extended_native_rows_do_not_become_partial_data(self):
        invalid = ["INSERT INTO `synthetic` (`ID`) VALUES (1),(2);\n",
                   "INSERT INTO `synthetic` (`ID`) VALUES (1); SELECT 2;\n",
                   "INSERT INTO `synthetic` (`ID`) VALUES (NOW());\n",
                   "INSERT INTO `synthetic` VALUES (1);\n",
                   "INSERT INTO `synthetic` (`ID`, `ID`) VALUES (1,2);\n",
                   "INSERT INTO `synthetic` (`ID`, `TEXT`) VALUES (1);\n",
                   "INSERT INTO `synthetic` (`ID`) VALUES (1)\n"]
        for sql in invalid:
            with self.subTest(sql=sql), self.assertRaises(dump.Stop):
                list(dump.stream_dump_rows(io.StringIO(sql), {'synthetic'}))

    def test_native_projection_checks_unselected_headers_before_filtering(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            ddl = create('selected', [('ID', 'int')])
            for extra in ("INSERT INTO `not_declared` (`ID`) VALUES (1);\n",
                          "INSERT INTO `selected` (`MISSING`) VALUES (1);\n"):
                path = self.file(root, ddl + extra)
                with self.assertRaises(dump.Stop):
                    list(dump.checked_dump_rows(path, set()))

    def test_native_inline_primary_key_order_and_declared_fields(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = self.file(Path(tmp), create('synthetic', [('LEFT_ID', 'int'), ('RIGHT_ID', 'int')],
                                               ('RIGHT_ID', 'LEFT_ID')))
            fields, keys = schema.inspect_ddl(path)
            self.assertEqual(fields['synthetic'], {'LEFT_ID', 'RIGHT_ID'})
            self.assertEqual(keys['synthetic'], ['RIGHT_ID', 'LEFT_ID'])

    def test_inline_primary_rejects_unknown_duplicate_or_prefix_expression_columns(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            for primary in ('`MISSING`', '`ID`,`ID`', '`ID`(4)', 'ID', '(lower(`ID`))'):
                text = 'CREATE TABLE `synthetic` (\n  `ID` int,\n  PRIMARY KEY (' + primary + ')\n) ENGINE=InnoDB;\n'
                with self.subTest(primary=primary), self.assertRaises(schema.Stop):
                    schema.inspect_ddl(self.file(root, text))

    def test_inline_and_alter_primary_conflict_is_rejected(self):
        with tempfile.TemporaryDirectory() as tmp:
            text = (create('synthetic', [('ID', 'int'), ('OTHER', 'int')], ('ID',)) +
                    'ALTER TABLE `synthetic`\n ADD PRIMARY KEY (`OTHER`);\n')
            with self.assertRaises(schema.Stop):
                schema.inspect_ddl(self.file(Path(tmp), text))

    def test_duplicate_inline_primary_is_rejected(self):
        with tempfile.TemporaryDirectory() as tmp:
            text = ('CREATE TABLE `synthetic` (\n `ID` int,\n PRIMARY KEY (`ID`),\n'
                    ' PRIMARY KEY (`ID`)\n) ENGINE=InnoDB;\n')
            with self.assertRaises(schema.Stop):
                schema.inspect_ddl(self.file(Path(tmp), text))

    def test_truncated_native_create_or_alter_is_not_metadata_evidence(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            for text in ('CREATE TABLE `synthetic` (\n `ID` int,\n PRIMARY KEY (`ID`)\n',
                         create('synthetic', [('ID', 'int')]) + 'ALTER TABLE `synthetic`\n'):
                with self.subTest(text=text), self.assertRaises(schema.Stop):
                    schema.inspect_ddl(self.file(root, text))

    def test_native_physical_header_is_not_an_alias_for_another_schema(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            path = self.file(root, native_header() + RESTORE_MODE)
            rbac.source_schema(path, 'migration_lab_synthetic_intra')
            with self.assertRaises(rbac.Stop):
                rbac.source_schema(path, 'intra_dev')
            path = self.file(root, native_header() + 'USE `intra_dev`;\n' + RESTORE_MODE)
            with self.assertRaises(rbac.Stop):
                rbac.source_schema(path, 'migration_lab_synthetic_intra')

    def test_actual_rbac_export_accepts_native_shape_without_rewriting_source(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            text = native_header()
            records = {'rols': ['0'], 'usuaris': ['7', "'0'"],
                       'apartats': ['11', "'0'", "''", 'NULL'],
                       'funcionalitats': ['12', "'0'"]}
            for table, columns in rbac.TABLES.items():
                fields = [(name, 'varchar(100)' if name in rbac.TEXT_FIELDS else 'int') for name in columns]
                text += create(table, fields, rbac.PRIMARY[table])
                if table in records:
                    text += ('INSERT INTO `' + table + '` (' + ','.join('`'+c+'`' for c in columns) +
                             ') VALUES (' + ','.join(records[table]) + ');\n')
            path = self.file(root, text + RESTORE_MODE)
            original = path.read_bytes()
            report = rbac.export_snapshot(path, root/'rbac.json', dump.sha256(path),
                                         physical_schema='migration_lab_synthetic_intra')
            data = json.loads((root/'rbac.json').read_text())
            self.assertEqual(data['rols'], [{'ID': 0}])
            self.assertEqual(data['usuaris'], [{'ID': 7, 'ROLS': '0'}])
            self.assertEqual(report['physical_source_schema'], 'migration_lab_synthetic_intra')
            self.assertFalse(report['authorization_applied'])
            self.assertEqual(path.read_bytes(), original)

    def test_administrative_header_coverage_still_checks_native_columns(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            columns = admin.COPY_COLUMNS
            ddl = create('factures', [(c, 'varchar(200)') for c in columns])
            header = 'INSERT INTO `factures` (' + ','.join('`'+c+'`' for c in columns) + ') VALUES ('
            text = native_header('migration_lab_synthetic_gestio') + ddl + header + ','.join('NULL' for _ in columns) + ');\n' + RESTORE_MODE
            path = self.file(root, text)
            self.assertEqual(set(admin._coverage(path, columns, original=True, require_alias_mode=True)), set(columns))
            text = text.replace('`id`,`factura_relacionada`', '`factura_relacionada`', 1)
            path = self.file(root, text)
            with self.assertRaises(admin.Stop):
                admin._coverage(path, columns, original=True, require_alias_mode=True)

    def test_thousands_of_native_headers_bound_metadata_and_preserve_all_rows(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            text = create('synthetic', [('ID', 'int'), ('TEXT', 'varchar(100)')])
            text += ''.join("INSERT INTO `synthetic` (`ID`,`TEXT`) VALUES (" + str(i) + ",'kept');\n"
                            for i in range(1200))
            path = self.file(root, text)
            wrapped = dump._ProjectionColumnSource(path)
            dump.dump_column_metadata(wrapped)
            self.assertEqual(len(wrapped.headers), 1)
            rows = list(dump.checked_dump_rows(path, {'synthetic'}))
            self.assertEqual(len(rows), 1200)
            self.assertEqual(rows[-1][1]['ID'], '1199')
            # A later distinct or duplicate-column header must still be checked.
            for suffix in ("INSERT INTO `synthetic` (`ID`,`MISSING`) VALUES (1200,'no');\n",
                           "INSERT INTO `synthetic` (`ID`,`TEXT`,`TEXT`) VALUES (1200,'no','no');\n"):
                path = self.file(root, text + suffix)
                with self.assertRaises(dump.Stop):
                    list(dump.checked_dump_rows(path, {'synthetic'}))

    def test_administrative_metadata_dedup_does_not_hide_later_invalid_headers(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            columns = admin.COPY_COLUMNS
            text = native_header() + create('factures', [(c, 'varchar(100)') for c in columns])
            header = 'INSERT INTO `factures` (' + ','.join('`'+c+'`' for c in columns) + ') VALUES '
            text += ''.join(header + '(' + ','.join('NULL' for _ in columns) + ');\n' for _ in range(1200))
            path = self.file(root, text + RESTORE_MODE)
            wrapped = admin._CoveredSource(path, require_alias_mode=True)
            dump.dump_column_metadata(wrapped)
            self.assertEqual(len(wrapped.headers), 1)
            bad = header.replace('`id`,`factura_relacionada`', '`id`,`id`,`factura_relacionada`')
            bad += '(' + ','.join('NULL' for _ in range(len(columns)+1)) + ');\n'
            path = self.file(root, text + bad + RESTORE_MODE)
            with self.assertRaises(admin.Stop):
                admin._coverage(path, columns, original=True, require_alias_mode=True)
            # The shared SIF metadata collector uses the same bounded policy.
            text = native_header()
            for table, fields in admin.ALIAS_COLUMNS.items():
                text += create(table, [(c, 'varchar(100)') for c in fields])
                header = 'INSERT INTO `' + table + '` (' + ','.join('`'+c+'`' for c in fields) + ') VALUES '
                text += ''.join(header + '(' + ','.join('NULL' for _ in fields) + ');\n' for _ in range(1200))
            path = self.file(root, text + RESTORE_MODE)
            alias = admin._AliasSnapshot(path)
            dump.dump_column_metadata(alias)
            alias.verify()
            self.assertEqual({table: len(headers) for table, headers in alias.headers.items()},
                             {table: 1 for table in admin.ALIAS_COLUMNS})


if __name__ == '__main__':
    unittest.main()
