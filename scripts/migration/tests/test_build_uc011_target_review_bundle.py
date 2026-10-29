#!/usr/bin/env python3
"""Synthetic, no DB, no remote resources. Python -m unittest this file."""
import importlib.util
import json
import tempfile
import unittest
from pathlib import Path

MODULE = Path(__file__).resolve().parents[1] / "build_uc011_target_review_bundle.py"
SPEC = importlib.util.spec_from_file_location("uc011_bundle", MODULE)
mod = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(mod)

FIXTURES = {
    "legacy": "id,num,tipus,any,ordre,PERSONAL_NIF\n9123,A2024/000123,A,2024,123,SECRET_NIF\n",
    "sif": "UUID_FACTURA,IDEMPOTENCY_KEY,NUM_VISIBLE,TIPUS_SERIE,ANY_FACT,NUM_SEQ,ESTAT_FACTURA,ESTAT_AEAT,SOURCE_CHANNEL\nuuid-1,key-1,A2024/123,A,2024,123,HISTORICAL,NO_VERIFACTU,MIGRACIO\n",
    "claims": "SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY\nHISTORIC_WEB_FACTURES,9123,uuid-1,key-1\n",
    "relations": "SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,UUID_FACTURA\nHISTORIC_WEB_FACTURES,9123,HISTORIC_LINK,uuid-1\n",
}


class PrivateBundleTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(prefix="uc011_test_")
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.inputs = {}
        for name, value in FIXTURES.items():
            path = self.root / (name + ".csv")
            path.write_text(value, encoding="utf-8")
            self.inputs[name] = path
        self.output = self.root / "private.json"

    def test_full_csv_to_review_only_json(self):
        summary = mod.build(self.inputs, self.output, ",")
        self.assertTrue(summary["read_only"])
        self.assertFalse(summary["ready_for_import"])
        self.assertEqual(summary["row_counts"], dict.fromkeys(FIXTURES, 1))
        self.assertEqual(summary["bundle_sha256"], mod.digest(self.output))
        self.assertEqual(self.output.stat().st_mode & 0o777, 0o600)
        content = self.output.read_text(encoding="utf-8")
        self.assertNotIn("SECRET_NIF", content)
        self.assertEqual(set(json.loads(content)), set(FIXTURES))
        self.assertEqual(json.loads(content)["legacy"][0]["num"], "A2024/000123")

    def test_refuses_overwrite(self):
        mod.build(self.inputs, self.output, ",")
        with self.assertRaisesRegex(ValueError, "PRIVATE_OUTPUT_NOT_ALLOWED"):
            mod.build(self.inputs, self.output, ",")

    def test_refuses_missing_header_and_duplicate_columns(self):
        self.inputs["claims"].write_text("WRONG,SOURCE_ID\nA,9123\n", encoding="utf-8")
        with self.assertRaisesRegex(ValueError, "INVALID_CSV_HEADER"):
            mod.build(self.inputs, self.output, ",")
        self.inputs["claims"].write_text("SOURCE_TYPE,SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY\na,b,9123,u,k\n", encoding="utf-8")
        with self.assertRaisesRegex(ValueError, "INVALID_CSV_HEADER"):
            mod.build(self.inputs, self.output, ",")

    def test_refuses_incomplete_csv_row(self):
        self.inputs["claims"].write_text("SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY\nx,1,u\n", encoding="utf-8")
        with self.assertRaisesRegex(ValueError, "INVALID_CSV_ROW"):
            mod.build(self.inputs, self.output, ",")

    def test_refuses_repo_output(self):
        with self.assertRaisesRegex(ValueError, "PRIVATE_OUTPUT_NOT_ALLOWED"):
            mod.build(self.inputs, mod.REPO_ROOT / "private.json", ",")

    def test_refuses_repo_source(self):
        self.inputs["legacy"] = MODULE
        with self.assertRaisesRegex(ValueError, "PRIVATE_SOURCE_IN_REPOSITORY"):
            mod.build(self.inputs, self.output, ",")

    def test_refuses_empty_or_oversized_source(self):
        self.inputs["legacy"].write_text("", encoding="utf-8")
        with self.assertRaisesRegex(ValueError, "INVALID_CSV_HEADER"):
            mod.build(self.inputs, self.output, ",")
        self.inputs["legacy"].write_text(FIXTURES["legacy"], encoding="utf-8")
        old = mod.MAX_BYTES
        try:
            mod.MAX_BYTES = 1
            with self.assertRaisesRegex(ValueError, "INVALID_PRIVATE_CSV"):
                mod.build(self.inputs, self.output, ",")
        finally:
            mod.MAX_BYTES = old


if __name__ == "__main__":
    unittest.main()
