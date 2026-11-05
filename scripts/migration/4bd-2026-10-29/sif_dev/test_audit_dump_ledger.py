#!/usr/bin/env python3
"""Synthetic no-MySQL checks for the offline SIF migration audit."""
import hashlib
import importlib.util
import tempfile
import unittest
import zipfile
from pathlib import Path

module_path = Path(__file__).with_name("audit_dump_ledger.py")
spec = importlib.util.spec_from_file_location("audit_sif_ledger", module_path)
audit = importlib.util.module_from_spec(spec)
spec.loader.exec_module(audit)


class OfflineLedgerTest(unittest.TestCase):
    def test_complete_single_file_and_digest(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            repo = root / "repo"
            migrations = repo / "sif/database/migrations"
            migrations.mkdir(parents=True)
            source = b"CREATE TABLE IF NOT EXISTS new_table (ID INT);\n"
            (migrations / "first.sql").write_bytes(source)
            digest = hashlib.sha256(source).hexdigest()
            archive = root / "dump.zip"
            with zipfile.ZipFile(archive, "w") as z:
                z.writestr("sif.sql",
                    "CREATE TABLE `course_change_event` (\n"
                    "  `UUID_EVENT` CHAR(36) NOT NULL,\n"
                    "  `SOURCE_ENROLLMENT_ID` BIGINT NOT NULL,\n"
                    "  `STATUS` VARCHAR(30) NOT NULL\n"
                    ") ENGINE=InnoDB;\n"
                    "INSERT INTO `sif_schema_migration` (`MIGRATION_FILE`,`SHA256`,`APPLIED_AT`) VALUES\n"
                    "('first.sql','" + digest + "','2026-10-29 01:00:00');\n")
            result = audit.compare(repo, archive)
            plain = root / "sif.sql"
            with zipfile.ZipFile(archive) as z:
                plain.write_bytes(z.read("sif.sql"))
            self.assertEqual(audit.compare(repo, plain), result)
            self.assertEqual(result["applied_count"], 1)
            self.assertEqual(result["pending_count"], 0)
            self.assertEqual(result["mismatches"], [])
            self.assertTrue(result["canonical_course_change_event"])

    def test_comments_are_not_operations_and_dml_is_never_an_additive_go(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);migrations=root/'repo/sif/database/migrations';migrations.mkdir(parents=True)
            (migrations/'comment_only.sql').write_text('-- DROP TABLE fake;\n-- CREATE TABLE imaginary (ID INT);\n/* UPDATE factura SET TOTAL=0; */\nSELECT 1;\n')
            (migrations/'data_backfill.sql').write_text('INSERT INTO historical_invoice_legacy_coverage (SOURCE_ID) SELECT 1;\n')
            (migrations/'trigger_change.sql').write_text('DROP TRIGGER IF EXISTS old_guard;\n')
            archive=root/'dump.zip'
            with zipfile.ZipFile(archive,'w') as z:z.writestr('sif.sql','-- empty technical snapshot\n')
            result={row['name']:row for row in audit.compare(root/'repo',archive)['pending']}
            self.assertFalse(result['comment_only.sql']['contains_nonadditive_ddl'])
            self.assertFalse(result['comment_only.sql']['contains_data_writes'])
            self.assertEqual(result['data_backfill.sql']['data_write_targets'],['historical_invoice_legacy_coverage'])
            self.assertTrue(result['trigger_change.sql']['contains_drop_or_truncate'])

    def test_inherited_fk_collation_mismatch_is_reviewed_before_ddl(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);migrations=root/'repo/sif/database/migrations';migrations.mkdir(parents=True)
            (migrations/'scope.sql').write_text(
                'ALTER TABLE fund ADD COLUMN SOURCE_UUID CHAR(36) NULL, '
                'ADD CONSTRAINT fk_scope FOREIGN KEY (SOURCE_UUID) REFERENCES factura(UUID_FACTURA);\n')
            snapshot=root/'sif.sql';snapshot.write_text(
                'CREATE TABLE `factura` (\n'
                '  `UUID_FACTURA` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL\n'
                ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n'
                'CREATE TABLE `fund` (\n'
                '  `ID` int NOT NULL\n'
                ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;\n')
            result=audit.compare(root/'repo',snapshot)
            issues=result['pending'][0]['foreign_key_collation_issues']
            self.assertEqual(result['foreign_key_collation_issue_count'],1)
            self.assertEqual(issues[0]['code'],'TEXT_FOREIGN_KEY_COLLATION_MISMATCH')
            self.assertEqual(issues[0]['column_collation'],'utf8mb4_0900_ai_ci')
            self.assertEqual(issues[0]['referenced_collation'],'utf8mb4_unicode_ci')
            # An explicit compatible collation does not need to change the table default.
            (migrations/'scope.sql').write_text(
                'ALTER TABLE fund ADD COLUMN SOURCE_UUID CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL, '
                'ADD CONSTRAINT fk_scope FOREIGN KEY (SOURCE_UUID) REFERENCES factura(UUID_FACTURA);\n')
            self.assertEqual(audit.compare(root/'repo',snapshot)['foreign_key_collation_issue_count'],0)

    def test_omitted_table_collation_is_unproven_not_a_match(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);migrations=root/'repo/sif/database/migrations';migrations.mkdir(parents=True)
            (migrations/'scope.sql').write_text(
                'ALTER TABLE fund ADD COLUMN SOURCE_UUID CHAR(36) NULL, '
                'ADD CONSTRAINT fk_scope FOREIGN KEY (SOURCE_UUID) REFERENCES factura(UUID_FACTURA);\n')
            snapshot=root/'sif.sql';snapshot.write_text(
                'CREATE TABLE `factura` (\n'
                '  `UUID_FACTURA` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL\n'
                ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n'
                'CREATE TABLE `fund` (\n  `ID` int NOT NULL\n'
                ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n')
            issue=audit.compare(root/'repo',snapshot)['pending'][0]['foreign_key_collation_issues'][0]
            self.assertEqual(issue['code'],'TEXT_FOREIGN_KEY_COLLATION_UNPROVEN')
            self.assertIsNone(issue['column_collation'])
            self.assertEqual(issue['referenced_collation'],'utf8mb4_unicode_ci')
            self.assertIn('ADDED_COLUMN_COLLATION_NOT_EXPLICIT_IN_DUMP',issue['review_reasons'])

    def test_unproven_parent_column_collation_is_reviewed_too(self):
        physical={'fund':{'collation':'utf8mb4_unicode_ci','columns':{}},
                  'factura':{'collation':None,'columns':{'UUID_FACTURA':{'type':'char','length':36,'collation':None}}}}
        sql='ALTER TABLE fund ADD COLUMN SOURCE_UUID CHAR(36) NULL, ADD CONSTRAINT fk FOREIGN KEY (SOURCE_UUID) REFERENCES factura(UUID_FACTURA);'
        issue=audit.inherited_foreign_key_collation_issues(sql,physical)[0]
        self.assertEqual(issue['code'],'TEXT_FOREIGN_KEY_COLLATION_UNPROVEN')
        self.assertIn('REFERENCED_COLLATION_NOT_EXPLICIT_IN_DUMP',issue['review_reasons'])
        del physical['factura']['columns']['UUID_FACTURA']
        issue=audit.inherited_foreign_key_collation_issues(sql,physical)[0]
        self.assertIn('REFERENCED_TEXT_COLUMN_NOT_PROVEN_IN_DUMP',issue['review_reasons'])

    def test_hash_mismatch_fail_closed(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            repo = root / "repo"
            migration = repo / "sif/database/migrations"
            migration.mkdir(parents=True)
            (migration / "first.sql").write_text("SELECT 1;\n")
            archive = root / "dump.zip"
            with zipfile.ZipFile(archive, "w") as z:
                z.writestr("sif.sql",
                    "INSERT INTO `sif_schema_migration` (`MIGRATION_FILE`,`SHA256`) VALUES\n"
                    "('first.sql','" + "a"*64 + "');\n")
            self.assertEqual(audit.compare(repo, archive)["mismatches"][0]["status"], "HASH_CHANGED")


if __name__ == "__main__":
    unittest.main()
