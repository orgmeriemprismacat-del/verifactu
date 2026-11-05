"""Physical schema declarations in untouched SQL/one-member ZIP exports."""
from pathlib import Path
import hashlib
import tempfile
import unittest
import zipfile

import export_intra_rbac_snapshot as exporter


class CurrentTargetZipSchema(unittest.TestCase):
    def archive(self, path, members):
        with zipfile.ZipFile(path, 'w', compression=zipfile.ZIP_DEFLATED) as target:
            for name, raw in members.items():
                target.writestr(name, raw)

    def test_single_sql_member_keeps_actual_physical_header_and_archive_bytes(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / 'current_sif.zip'
            sql = (b'-- MySQL dump 10.13 Distrib 8.0.40\n'
                   b'-- Host: localhost    Database: migration_lab_synthetic_sif\n'
                   b'CREATE TABLE `synthetic` (\n `ID` int\n) ENGINE=InnoDB;\n')
            self.archive(path, {'physical.sql': sql, 'readme.txt': b'no second SQL member'})
            before = hashlib.sha256(path.read_bytes()).hexdigest()
            exporter.source_schema(path, 'migration_lab_synthetic_sif')
            self.assertEqual(hashlib.sha256(path.read_bytes()).hexdigest(), before)
            with zipfile.ZipFile(path) as source:
                self.assertEqual(source.read('physical.sql'), sql)
            with self.assertRaises(exporter.Stop):
                exporter.source_schema(path, 'migration_lab_other_sif')
            self.assertEqual(sorted(p.name for p in path.parent.iterdir()), ['current_sif.zip'])

    def test_ambiguous_or_missing_sql_members_are_rejected_without_extraction(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / 'ambiguous.zip'
            sql = b'-- Database: `migration_lab_synthetic_sif`\n'
            for members in ({'one.sql': sql, 'two.SQL': sql}, {'not-sql.txt': sql}):
                self.archive(path, members)
                with self.subTest(members=list(members)), self.assertRaises(ValueError):
                    exporter.source_schema(path, 'migration_lab_synthetic_sif')
                self.assertEqual(sorted(p.name for p in path.parent.iterdir()), ['ambiguous.zip'])

    def test_plain_phpmyadmin_and_native_declarations_preserve_prior_scope(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / 'current.sql'
            for raw in ('-- Database: `intra_dev`\n', 'USE `intra_dev`;\n',
                        '-- Host: localhost    Database: intra_dev\n'):
                path.write_text(raw)
                exporter.source_schema(path, 'intra_dev')
            with self.assertRaises(exporter.Stop):
                exporter.source_schema(path, 'sif_dev')


if __name__ == '__main__':
    unittest.main()
