#!/usr/bin/env python3
"""Offline UC011 R CSV bundle regression with synthetic documents only."""
from __future__ import annotations

import importlib.util
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest

HERE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(HERE))
SPEC = importlib.util.spec_from_file_location("uc011_r_review_bundle",
    HERE / "build_uc011_r_review_bundle.py")
assert SPEC and SPEC.loader
mod = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(mod)

LEGACY = (
    "id,tipus,entitat,factura_relacionada,num,cif\n"
    "10,A,Asso,800,A2024/10,SENSITIVE_NIF\n"
    "11,R,Asso,800,R2024/5,SENSITIVE_NIF\n"
)
SIF = (
    "SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,UUID_FACTURA,NUM_VISIBLE,TIPUS_SERIE,"
    "ESTAT_FACTURA,ESTAT_AEAT,SOURCE_CHANNEL,BILLING_NOM_RAO\n"
    "HISTORIC_WEB_FACTURES,10,HISTORIC_LINK,11111111-2222-3333-4444-555555555555,"
    "A2024/10,A,HISTORICAL,NO_VERIFACTU,MIGRACIO,SENSITIVE_CUSTOMER\n"
)


class Uc011PrivateRReviewTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory(prefix="uc011_r_bundle_")
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        self.legacy = self.root / "legacy.csv"
        self.sif = self.root / "sif.csv"
        self.out = self.root / "private-r-review.json"
        self.legacy.write_text(LEGACY, encoding="utf-8")
        self.sif.write_text(SIF, encoding="utf-8")

    def test_build_private_bundle_preserves_identity_without_pii(self):
        summary = mod.build(self.legacy, self.sif, self.out)
        self.assertEqual(summary["row_counts"], {"invoices": 2, "sif_origins": 1})
        self.assertFalse(summary["ready_for_import"])
        self.assertFalse(summary["payment_written"])
        self.assertFalse(summary["fiscal_mode_inferred"])
        self.assertEqual(self.out.stat().st_mode & 0o777, 0o600)
        data = self.out.read_text(encoding="utf-8")
        self.assertNotIn("SENSITIVE_NIF", data)
        self.assertNotIn("SENSITIVE_CUSTOMER", data)
        bundle = json.loads(data)
        self.assertEqual(bundle["invoices"][1]["id"], "11")
        self.assertEqual(bundle["sif_origins"][0]["ESTAT_AEAT"], "NO_VERIFACTU")
        self.assertEqual(summary["bundle_sha256"], mod.digest(self.out))

    def test_no_overwrite_on_replay(self):
        mod.build(self.legacy, self.sif, self.out)
        with self.assertRaisesRegex(ValueError, "PRIVATE_OUTPUT_NOT_ALLOWED"):
            mod.build(self.legacy, self.sif, self.out)

    def test_missing_input_column_is_error(self):
        self.sif.write_text(SIF.replace("TIPUS_SERIE,", ""), encoding="utf-8")
        with self.assertRaisesRegex(ValueError, "INVALID_CSV_HEADER"):
            mod.build(self.legacy, self.sif, self.out)

    def test_missing_row_field_is_error(self):
        self.legacy.write_text("id,tipus,entitat,factura_relacionada,num\n10,A,Asso,800\n", encoding="utf-8")
        with self.assertRaisesRegex(ValueError, "INVALID_CSV_ROW"):
            mod.build(self.legacy, self.sif, self.out)

    def test_empty_sif_requires_explicit_override(self):
        self.sif.write_text(SIF.split("\n")[0] + "\n", encoding="utf-8")
        with self.assertRaisesRegex(ValueError, "EMPTY_SIF_ORIGIN_EXPORT_REQUIRES_REVIEW"):
            mod.build(self.legacy, self.sif, self.out)
        summary = mod.build(self.legacy, self.sif, self.out, allow_empty_sif=True)
        self.assertEqual(summary["row_counts"]["sif_origins"], 0)
        self.assertFalse(summary["ready_for_import"])

    def test_symlinked_input_rejected(self):
        link = self.root / "link.csv"
        link.symlink_to(self.legacy)
        with self.assertRaisesRegex(ValueError, "PRIVATE_SOURCE_NOT_ALLOWED"):
            mod.build(link, self.sif, self.out)

    def test_output_inside_repository_rejected(self):
        with self.assertRaisesRegex(ValueError, "PRIVATE_OUTPUT_NOT_ALLOWED"):
            mod.build(self.legacy, self.sif, mod.REPO_ROOT / "synthetic-private.json")

    def test_delimiter_semicolon_and_quoted_input(self):
        legacy = LEGACY.replace(",", ";")
        sif = SIF.replace(",", ";")
        self.legacy.write_text(legacy, encoding="utf-8")
        self.sif.write_text(sif, encoding="utf-8")
        summary = mod.build(self.legacy, self.sif, self.out, delimiter=";")
        self.assertEqual(summary["row_counts"]["invoices"], 2)
        self.assertFalse(summary["ready_for_import"])

    def test_empty_legacy_does_not_invent_invoices(self):
        self.legacy.write_text("id,tipus,entitat,factura_relacionada,num\n", encoding="utf-8")
        with self.assertRaisesRegex(ValueError, "EMPTY_LEGACY_INVOICE_EXPORT"):
            mod.build(self.legacy, self.sif, self.out)

    def test_full_existing_multi_parent_lineage_is_not_deduplicated(self):
        lineage = self.root / "existing_rectifications.csv"
        lineage.write_text(
            "UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA,"
            "MODE_RECTIFICACIO,MOTIU,BILLING_NIF\\n"
            "aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee,"
            "11111111-2222-3333-4444-555555555555,DIFERENCIES,SYNTHETIC,SENSITIVE_NIF\\n"
            "aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee,"
            "22222222-3333-4444-5555-666666666666,DIFERENCIES,SYNTHETIC,SENSITIVE_NIF\\n",
            encoding="utf-8"
        )
        summary = mod.build(self.legacy, self.sif, self.out, rectification_csv=lineage)
        self.assertEqual(summary["row_counts"]["sif_rectifications"], 2)
        self.assertFalse(summary["ready_for_import"])
        self.assertFalse(summary["fiscal_mode_inferred"])
        bundle = json.loads(self.out.read_text(encoding="utf-8"))
        self.assertEqual(len(bundle["sif_rectifications"]), 2)
        self.assertNotIn("SENSITIVE_NIF", self.out.read_text(encoding="utf-8"))

    def test_lineage_missing_required_column_rejected(self):
        lineage = self.root / "existing_rectifications.csv"
        lineage.write_text(
            "UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO,MOTIU\\n"
            "aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee,DIFERENCIES,SYNTHETIC\\n",
            encoding="utf-8"
        )
        with self.assertRaisesRegex(ValueError, "INVALID_CSV_HEADER"):
            mod.build(self.legacy, self.sif, self.out, rectification_csv=lineage)

    def test_row_duplication_is_preserved_for_php_review(self):
        self.legacy.write_text(LEGACY + "11,R,Asso,800,R2024/5,SENSITIVE_NIF\n", encoding="utf-8")
        summary = mod.build(self.legacy, self.sif, self.out)
        self.assertEqual(summary["row_counts"]["invoices"], 3)
        self.assertEqual(len(json.loads(self.out.read_text())["invoices"]), 3)
        self.assertFalse(summary["ready_for_import"])


if __name__ == "__main__":
    unittest.main()
