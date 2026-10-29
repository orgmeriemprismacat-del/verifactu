#!/usr/bin/env python3
"""Opt-in ORIGINAL INTRA source regression; offline, aggregate-only, no MySQL.

This does not certify live intra_dev contents or authorize any role grant.
Set PRISMA_TEST_INTRA_SOURCE to the private historical SQL dump outside checkout.
Reuse the existing 4BD tokenizer and decoder instead of inventing a SQL parser.
"""
from __future__ import annotations

import copy
from decimal import Decimal
import os
from pathlib import Path
import sys
import unittest

HERE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(HERE / "4bd-2026-10-29"))
import generate_private_commercial_delta as dump
from nonfiscal_batch_runner import decode_sql
import private_io
import prepare_intra_rbac_backfill as rbac

PIN = "9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d"
ENV = "PRISMA_TEST_INTRA_SOURCE"
SOURCE = os.environ.get(ENV, "")
COLUMNS = {
    "rols": ("ID", "ROL"),
    "usuaris": ("ID", "ROLS"),
    "apartats": ("ID", "ROLS_VISUALITZAR", "ROLS_EDITAR", "ROLS_ENVIAR_MSG"),
    "funcionalitats": ("ID", "ROLS"),
}
EXPECTED = {
    "intra_user_role": 54,
    "intra_apartat_permission": 596,
    "intra_role_permission": 87,
}


def build_original_projection(path: Path):
    """Technical V2 review fixture, NEVER a claim about actual target state."""
    path = private_io.outside(path)
    if not path.is_file() or dump.sha256(path) != PIN:
        raise rbac.ReviewRequired("ORIGINAL_SOURCE_DIGEST_REVIEW_REQUIRED")
    result = {"schema": "intra_dev"}
    for table in COLUMNS:
        result[table] = []
    for table in rbac.TARGET_NAMES:
        result[table] = []
    for table, row in dump.dump_rows(path, set(COLUMNS)):
        cols = COLUMNS[table]
        if not set(cols).issubset(row):
            raise rbac.ReviewRequired("MISSING_TECHNICAL_SOURCE_COLUMN")
        projected = {}
        for col in cols:
            val = decode_sql(row[col])
            if col == "ID":
                if not isinstance(val, Decimal) or val != val.to_integral_value():
                    raise rbac.ReviewRequired("INVALID_SOURCE_TECHNICAL_ID")
                val = rbac.row_id(int(val), "ID")
            elif val is not None and not isinstance(val, str):
                raise rbac.ReviewRequired("INVALID_SOURCE_ROLE_FIELD")
            projected[col] = val
        result[table].append(projected)
    if dump.sha256(path) != PIN:
        raise rbac.ReviewRequired("ORIGINAL_SOURCE_CHANGED_DURING_PROJECTION")
    return result


@unittest.skipUnless(SOURCE, "SHA-pinned private original INTRA dump required")
class OriginalSourceReviewOnly(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.snapshot = build_original_projection(Path(SOURCE))
        cls.summary, cls.missing, cls.sources = rbac.analyze(
            cls.snapshot, allow_partial=True)

    def test_expected_role_catalog_has_name_proof(self):
        self.assertEqual(self.summary["source_rows"]["rols"], 13)
        self.assertTrue(self.summary["role_catalog_names_pinned"])
        self.assertEqual(self.summary["role_catalog_names_not_configurable_count"], 4)

    def test_missing_known_role_links_not_grants(self):
        self.assertEqual(self.summary["expected_rows"], EXPECTED)
        self.assertEqual(self.summary["missing_rows"], EXPECTED)
        self.assertFalse(self.summary["application_authorized"])

    def test_nine_acl_ambiguities_stay_review(self):
        self.assertEqual(self.summary["ambiguous_field_count"], 9)
        self.assertTrue(self.summary["preview_has_open_reviews"])
        self.assertTrue(self.summary["role_catalog_name_policy_review_required"])

    def test_strict_mode_fails_closed(self):
        with self.assertRaises(rbac.ReviewRequired):
            rbac.analyze(self.snapshot, allow_partial=False)

    def test_lab_only_candidate_excludes_unapproved_functions(self):
        lab = "migration_lab_intra_rbac_sourcecheck"
        sql = rbac.generate_sql(self.missing, self.sources,
                                self.summary["snapshot_sha256"], self.snapshot,
                                lab_schema=lab)
        self.assertEqual(sql.count("INSERT INTO "), 650)
        self.assertNotIn("INSERT INTO " + chr(96) + lab + chr(96) + "." +
                         chr(96) + "intra_role_permission" + chr(96), sql)
        self.assertNotIn(chr(96) + "intra_dev" + chr(96) + "." +
                         chr(96) + "usuaris" + chr(96), sql)
        self.assertIn("ROLLBACK;", sql)
        self.assertIn("REVIEW_UNKNOWN_LEGACY_ACL", sql)
        self.assertIn("REVIEW_UNAPPROVED_FUNCTION_READ", sql)
        self.assertIn("REVIEW_NOTIFICATION_ROLE_NAMES", sql)

    def test_same_id_catalog_rename_fails_fresh_export(self):
        updated = copy.deepcopy(self.snapshot)
        updated["rols"][0]["ROL"] += "X"
        self.assertEqual([x["ID"] for x in updated["rols"]],
                         [x["ID"] for x in self.snapshot["rols"]])
        with self.assertRaises(rbac.ReviewRequired):
            rbac.require_fresh_snapshot(self.snapshot, updated,
                                        allow_partial=True)

    def test_no_legacy_credentials_or_person_names_in_projection(self):
        self.assertTrue(all(set(row) == set(COLUMNS[name])
                            for name in COLUMNS for row in self.snapshot[name]))
        self.assertFalse(any("PASSWORD" in row or "NOM" in row or "USUARI" in row
                             for row in self.snapshot["usuaris"]))


if __name__ == "__main__":
    unittest.main()
