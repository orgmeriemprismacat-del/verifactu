"""The pending planner records the actual accepted SIF transport identity."""
import importlib.util
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch
import sif_snapshot

SIF = Path(__file__).resolve().parent/'sif_dev'
sys.path.insert(0,str(SIF))
spec=importlib.util.spec_from_file_location('sif_pending_snapshot_planner',SIF/'prepare_pending_migrations.py')
planner=importlib.util.module_from_spec(spec)
spec.loader.exec_module(planner)


class SifPendingSnapshotTests(unittest.TestCase):
    def test_prepared_manifest_records_plain_input_hash(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);migration=root/'repo/sif/database/migrations';migration.mkdir(parents=True)
            (migration/'pending.sql').write_text('CREATE TABLE pending (ID INT);\n')
            snapshot=root/'sif.sql'
            snapshot.write_text('CREATE TABLE `course_change_event` (\n'
                                '  `UUID_EVENT` CHAR(36),\n'
                                '  `SOURCE_ENROLLMENT_ID` INT,\n'
                                '  `STATUS` VARCHAR(30)\n) ENGINE=InnoDB;\n')
            result=planner.prepare(root/'repo',snapshot,root/'plan.json',strict_baseline=False)
            self.assertEqual(result['source_sif_sha256'],sif_snapshot.sha256(snapshot))
            self.assertEqual(result['pending_migration_count'],1)
            self.assertFalse(result['application_allowed'])

    def test_unproven_inherited_collation_requires_review_in_executable_plan(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);migration=root/'repo/sif/database/migrations';migration.mkdir(parents=True)
            (migration/'scope.sql').write_text('ALTER TABLE fund ADD COLUMN SOURCE_UUID CHAR(36) NULL, '
                'ADD CONSTRAINT fk_scope FOREIGN KEY (SOURCE_UUID) REFERENCES factura(UUID_FACTURA);\n')
            snapshot=root/'sif.sql';snapshot.write_text(
                'CREATE TABLE `course_change_event` (\n  `UUID_EVENT` CHAR(36),\n'
                '  `SOURCE_ENROLLMENT_ID` INT,\n  `STATUS` VARCHAR(30)\n) ENGINE=InnoDB;\n'
                'CREATE TABLE `factura` (\n  `UUID_FACTURA` CHAR(36) COLLATE utf8mb4_unicode_ci NOT NULL\n'
                ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n'
                'CREATE TABLE `fund` (\n  `ID` INT NOT NULL\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n')
            result=planner.prepare(root/'repo',snapshot,root/'plan.json',strict_baseline=False)
            self.assertTrue(result['files'][0]['requires_review'])
            self.assertEqual(result['preexisting_schema_and_destructive_migration_reviews'],['scope.sql'])
            self.assertEqual(result['files'][0]['foreign_key_collation_issues'][0]['code'],'TEXT_FOREIGN_KEY_COLLATION_UNPROVEN')
            self.assertFalse(result['application_allowed'])

    def test_unknown_delivery_stops_before_inventory_audit(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);snapshot=root/'sif.sql';snapshot.write_text('-- unknown source\n')
            baseline=root/'baseline.json'
            baseline.write_text(json.dumps({'sources':{'sif_dev':{'filename':'original.zip','sha256':'a'*64}}}))
            with patch.object(planner,'EXPECTED_BASELINE',baseline),patch.object(planner,'audit_dump') as audit:
                with self.assertRaisesRegex(planner.Stop,'dump has changed'):
                    planner.prepare(root/'repo',snapshot,root/'plan.json')
                audit.assert_not_called()
            self.assertFalse((root/'plan.json').exists())


if __name__=='__main__':unittest.main()
