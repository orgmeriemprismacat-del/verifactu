#!/usr/bin/env python3
"""Synthetic test for existing RBAC generator's isolated MySQL8 lab target.

No database connections, real identities, grants, credentials, or permissions.
"""
from __future__ import annotations
import importlib.util
import json
import tempfile
import unittest
from pathlib import Path

OWNER = Path(__file__).resolve().parents[1] / "prepare_intra_rbac_backfill.py"
spec = importlib.util.spec_from_file_location("canonical_intra_rbac", OWNER)
owner = importlib.util.module_from_spec(spec)
spec.loader.exec_module(owner)
BT = chr(96)
LAB = "migration_lab_intra_rbac_12345678"

def name(schema, table):
    return BT + schema + BT + "." + BT + table + BT

def snapshot():
    return {
        "schema": "intra_dev",
        "rols": [{"ID": 0, "ROL": "ROL_ZERO"}, {"ID": 1, "ROL": "ROL_ONE"}],
        "usuaris": [{"ID": 7, "ROLS": "0|1"}],
        "apartats": [{"ID": 2, "ROLS_VISUALITZAR": "1",
                      "ROLS_EDITAR": "0", "ROLS_ENVIAR_MSG": ""}],
        "funcionalitats": [{"ID": 3, "ROLS": "1"}],
        "intra_user_role": [],
        "intra_apartat_permission": [],
        "intra_role_permission": [],
    }

class LabTargetContract(unittest.TestCase):
    def generated(self, schema=None):
        data = snapshot()
        report, missing, rows = owner.analyze(data)
        return owner.generate_sql(missing, rows, report["snapshot_sha256"],
                                  data, lab_schema=schema)

    def test_default_target_unchanged_and_review_only(self):
        sql = self.generated()
        self.assertIn("USE " + BT + "intra_dev" + BT + ";", sql)
        self.assertIn(name("intra_dev", "rols"), sql)
        self.assertIn("ROLLBACK;", sql)
        self.assertNotIn("\nCOMMIT;", sql)

    def test_lab_rewrites_all_qualified_relations(self):
        sql = self.generated(LAB)
        self.assertIn("USE " + BT + LAB + BT + ";", sql)
        for table in owner.SOURCE_NAMES + owner.TARGET_NAMES:
            self.assertIn(name(LAB, table), sql)
            self.assertNotIn(name("intra_dev", table), sql)
        self.assertIn("ROLLBACK;", sql)
        self.assertNotIn("\nCOMMIT;", sql)
        self.assertIn("ROW_COUNT();", sql)
        self.assertIn("REVIEW_UNAPPROVED_FUNCTION_READ", sql)
        self.assertIn("@rbac_snapshot_ok", sql)
        self.assertIn("@rbac_post_snapshot_ok", sql)

    def test_lab_disallows_function_read_by_default(self):
        sql = self.generated(LAB)
        self.assertNotIn("INSERT INTO " + name(LAB, "intra_role_permission"), sql)
        self.assertIn("INSERT INTO " + name(LAB, "intra_user_role"), sql)
        self.assertIn("INSERT INTO " + name(LAB, "intra_apartat_permission"), sql)

    def test_explicit_function_read_is_still_rollback_only(self):
        data = snapshot()
        report, missing, rows = owner.analyze(data)
        sql = owner.generate_sql(missing, rows, report["snapshot_sha256"], data,
            lab_schema=LAB, include_function_read_candidate=True)
        self.assertIn("INSERT INTO " + name(LAB, "intra_role_permission"), sql)
        self.assertIn("ROLLBACK;", sql)
        self.assertNotIn("\nCOMMIT;", sql)

    def test_lab_schema_must_be_exactly_isolated(self):
        invalid = [
            "intra_dev", "intranet_prisma", "factures", "sif_dev",
            "migration_lab_intra_rbac_short",
            "migration_lab_intra_rbac_12345678" + BT,
            "migration_lab_intra_rbac_12345678;DROP",
            "migration_lab_intra_rbac_12345678.other",
            "migration_lab_intra_rbac_ABCDEFGH", "",
        ]
        for target in invalid:
            with self.subTest(target=target):
                with self.assertRaises(owner.ReviewRequired):
                    self.generated(target)

    def test_lab_schema_mysql_identifier_limit_is_fail_closed(self):
        prefix = "migration_lab_intra_rbac_"
        self.assertEqual(len(prefix), 25)
        accepted = prefix + "x" * 39   # 64 characters, MySQL maximum.
        refused = prefix + "x" * 40    # 65 characters; old regex allowed it.
        owner._approved_sql_schema(accepted)
        with self.assertRaisesRegex(owner.ReviewRequired, "RBAC_SQL_SCHEMA_NOT_APPROVED"):
            owner._approved_sql_schema(refused)
        with self.assertRaises(owner.ReviewRequired):
            self.generated(refused)

    def test_role_rename_invalidates_lab_digest_and_sql_gate(self):
        import copy
        original=snapshot()
        info,missing,source=owner.analyze(original)
        self.assertTrue(info["role_catalog_names_pinned"])
        sql=owner.generate_sql(missing,source,info["snapshot_sha256"],original,
                               lab_schema=LAB)
        self.assertIn("SHA2("+BT+"ROL"+BT+",256)",sql)
        self.assertNotIn("ROL_ZERO",sql)
        renamed=copy.deepcopy(original)
        renamed["rols"][0]["ROL"]="RENAMED"
        with self.assertRaises(owner.ReviewRequired):
            owner.generate_sql(missing,source,info["snapshot_sha256"],renamed,
                               lab_schema=LAB)

    def test_lab_still_requires_matching_reviewed_digest(self):
        data = snapshot()
        report, missing, rows = owner.analyze(data)
        data["usuaris"][0]["ROLS"] = "0"
        with self.assertRaises(owner.ReviewRequired):
            owner.generate_sql(missing, rows, report["snapshot_sha256"], data,
                               lab_schema=LAB)

    def test_cli_lab_target_is_private_and_rollback_only(self):
        with tempfile.TemporaryDirectory() as d:
            source = Path(d) / "input.json"
            out = Path(d) / "candidate.sql"
            data = snapshot()
            source.write_text(json.dumps(data), encoding="utf8")
            digest = owner.analyze(data)[0]["snapshot_sha256"]
            self.assertEqual(owner.main([
                "--input", str(source), "--approve-sha256", digest,
                "--lab-schema", LAB, "--emit-sql", str(out)]), 0)
            self.assertEqual(out.stat().st_mode & 0o777, 0o600)
            sql = out.read_text(encoding="utf8")
            self.assertIn("USE " + BT + LAB + BT + ";", sql)
            self.assertNotIn(name("intra_dev", "usuaris"), sql)
            self.assertIn("ROLLBACK;", sql)

    def test_cli_rejects_real_schema_as_lab_target(self):
        with tempfile.TemporaryDirectory() as d:
            source = Path(d) / "snapshot.json"
            out = Path(d) / "not-created.sql"
            data = snapshot()
            source.write_text(json.dumps(data), encoding="utf8")
            digest = owner.analyze(data)[0]["snapshot_sha256"]
            self.assertEqual(owner.main([
                "--input", str(source), "--approve-sha256", digest,
                "--lab-schema", "intra_dev", "--emit-sql", str(out)]), 2)
            self.assertFalse(out.exists())

if __name__ == "__main__":
    unittest.main()
