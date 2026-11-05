import importlib.util
import json
from pathlib import Path
import shutil
import tempfile
import unittest

HERE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location("sif_structure_export",HERE/"export_structure_sources.py")
module=importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class StructureSourcesTest(unittest.TestCase):
    def test_canonical_drift_is_refused(self):
        records=json.loads((HERE/"pending_baseline.json").read_text())["files"]
        with tempfile.TemporaryDirectory() as temp:
            repo=Path(temp)
            for record in records:
                target=repo/record["canonical_path"]
                target.parent.mkdir(parents=True,exist_ok=True)
                shutil.copyfile(module.REPO/record["canonical_path"],target)
            target=repo/records[0]["canonical_path"]
            target.write_text(target.read_text()+"\n-- unreviewed modification\n")
            with self.assertRaisesRegex(ValueError,"Canonical source changed"):
                module.export(repo)

    def test_drop_add_replacement_is_not_exported_as_add(self):
        outputs=module.export()
        manifest=json.loads(outputs["structure_manifest.json"])
        row=next(r for r in manifest["files"] if r["migration_file"]=="2026_10_27_000104_uc090_refund_review_grant.sql")
        self.assertIsNone(row["exported_sql"])
        self.assertTrue(row["direct_structure_objects"][0]["contains_drop"])
        self.assertIn("chk_uc090_review_action",row["direct_structure_objects"][0]["named_constraints"])

    def test_mixed_uc011_exports_table_without_backfill(self):
        outputs=module.export()
        manifest=json.loads(outputs["structure_manifest.json"])
        row=next(r for r in manifest["files"] if r["migration_file"]=="2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql")
        fragment=outputs[row["exported_sql"]]
        self.assertIn("CREATE TABLE IF NOT EXISTS historical_invoice_legacy_coverage",fragment)
        self.assertNotIn("INSERT INTO",fragment)
        self.assertFalse(row["application_allowed"])

    def test_all_pending_files_and_dynamic_changes_remain_visible(self):
        outputs=module.export()
        manifest=json.loads(outputs["structure_manifest.json"])
        self.assertEqual(88,len(manifest["files"]))
        self.assertEqual(59,sum(r["classification"].startswith("ADDITIVE") for r in manifest["files"]))
        checks=next(r for r in manifest["files"] if r["migration_file"]=="2026_10_29_000001_reconcile_existing_dashboard_checks.sql")
        self.assertEqual(8,len(checks["literal_prepared_structure_objects"]))
        capacity=next(r for r in manifest["files"] if r["migration_file"]=="2026_10_26_000002_uc087_academic_participant_capacity.sql")
        self.assertEqual("NIF_CIF",capacity["metadata_dependent_structure_change"]["column"])

    def test_literal_semicolon_and_comment_are_not_ddl_boundaries(self):
        sql="-- ALTER TABLE ignored ADD COLUMN X INT;\nCREATE TABLE a (ID INT, TEXT_VALUE VARCHAR(50) DEFAULT 'x; ALTER TABLE fake');\nALTER TABLE a ADD COLUMN B INT;"
        blocks=module.ddl_blocks(sql)
        self.assertEqual(2,len(blocks))
        self.assertTrue(blocks[0]["sql"].endswith("DEFAULT 'x; ALTER TABLE fake');"))


if __name__=="__main__":
    unittest.main()
