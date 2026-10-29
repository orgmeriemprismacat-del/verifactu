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
