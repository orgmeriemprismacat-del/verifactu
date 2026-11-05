"""The pending planner records the actual accepted SIF transport identity."""
import copy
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

    def test_original_inventory_remains_reproducible(self):
        pending=["original_%03d.sql" % number for number in range(88)]
        report={"applied_count":58,"canonical_count":146,
                "pending":[{"name":name} for name in pending]}
        planner.validate_reviewed_inventory(Path('/unused'),report,pending)

    def test_only_exact_content_pinned_capacity_append_is_accepted(self):
        pending=["original_%03d.sql" % number for number in range(88)]
        report={"applied_count":58,"canonical_count":147,
                "pending":[{"name":name} for name in pending]}
        name=next(iter(planner.REVIEWED_EXTENSIONS))
        canonical=Path(__file__).resolve().parents[3]/'sif/database/migrations'/name
        self.assertEqual(sif_snapshot.sha256(canonical),planner.REVIEWED_EXTENSIONS[name])
        report['pending'].append({'name':name})
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);directory=root/'sif/database/migrations';directory.mkdir(parents=True)
            extension=directory/name;extension.write_bytes(canonical.read_bytes())
            planner.validate_reviewed_inventory(root,report,pending)
            extension.write_text(extension.read_text()+'-- unreviewed change\n')
            with self.assertRaisesRegex(planner.Stop,'extension SHA256 drift'):
                planner.validate_reviewed_inventory(root,report,pending)
            extension.unlink()
            with self.assertRaisesRegex(planner.Stop,'extension SHA256 drift'):
                planner.validate_reviewed_inventory(root,report,pending)

    def test_unknown_append_missing_predecessor_or_ledger_count_is_rejected(self):
        pending=["original_%03d.sql" % number for number in range(88)]
        baseline={"applied_count":58,"canonical_count":146,
                  "pending":[{"name":name} for name in pending]}
        variants=[]
        unknown=copy.deepcopy(baseline);unknown['canonical_count']=147
        unknown['pending'].append({'name':'2026_10_31_unreviewed.sql'});variants.append(unknown)
        missing=copy.deepcopy(baseline);missing['canonical_count']=145
        missing['pending'].pop();variants.append(missing)
        count=copy.deepcopy(baseline);count['canonical_count']=147;variants.append(count)
        ledger=copy.deepcopy(baseline);ledger['applied_count']=59;variants.append(ledger)
        renamed=copy.deepcopy(baseline);renamed['pending'][-1]['name']='renamed.sql';variants.append(renamed)
        for report in variants:
            with self.subTest(report=report),self.assertRaisesRegex(planner.Stop,'inventory drift'):
                planner.validate_reviewed_inventory(Path('/unused'),report,pending)

    def test_baseline_checks_append_requires_exact_capacity_predecessor_and_content(self):
        pending=["original_%03d.sql" % number for number in range(88)]
        names=list(planner.REVIEWED_EXTENSIONS)
        self.assertEqual(names,[
            '2026_10_30_000001_widen_uc090_reviewer_action_code.sql',
            '2026_10_30_000002_reconcile_registered_baseline_checks.sql'])
        with tempfile.TemporaryDirectory() as tmp:
            checkout=Path(tmp);directory=checkout/'sif/database/migrations';directory.mkdir(parents=True)
            for name in names:
                source=Path(__file__).resolve().parents[3]/'sif/database/migrations'/name
                (directory/name).write_bytes(source.read_bytes())
            report={'applied_count':58,'canonical_count':148,
                    'pending':[{'name':name} for name in [*pending,*names]]}
            planner.validate_reviewed_inventory(checkout,report,pending)
            skipped=copy.deepcopy(report);skipped['canonical_count']=147
            skipped['pending']=[row for row in skipped['pending'] if row['name']!=names[0]]
            with self.assertRaisesRegex(planner.Stop,'inventory drift'):
                planner.validate_reviewed_inventory(checkout,skipped,pending)
            extension=directory/names[1];original=extension.read_bytes()
            extension.write_bytes(original+b'\n-- unreviewed baseline CHECK change\n')
            with self.assertRaisesRegex(planner.Stop,'extension SHA256 drift'):
                planner.validate_reviewed_inventory(checkout,report,pending)
            extension.unlink()
            with self.assertRaisesRegex(planner.Stop,'extension SHA256 drift'):
                planner.validate_reviewed_inventory(checkout,report,pending)

    def test_duplicate_pending_identity_and_symlinked_extension_are_rejected(self):
        pending=["original_%03d.sql" % number for number in range(88)]
        report={'applied_count':58,'canonical_count':146,
                'pending':[{'name':name} for name in [*pending,pending[0]]]}
        with self.assertRaisesRegex(planner.Stop,'inventory drift'):
            planner.validate_reviewed_inventory(Path('/unused'),report,pending)
        name=next(iter(planner.REVIEWED_EXTENSIONS))
        source=Path(__file__).resolve().parents[3]/'sif/database/migrations'/name
        with tempfile.TemporaryDirectory() as tmp:
            checkout=Path(tmp);directory=checkout/'sif/database/migrations';directory.mkdir(parents=True)
            (directory/name).symlink_to(source)
            report={'applied_count':58,'canonical_count':147,
                    'pending':[{'name':value} for value in [*pending,name]]}
            with self.assertRaisesRegex(planner.Stop,'extension SHA256 drift'):
                planner.validate_reviewed_inventory(checkout,report,pending)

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
