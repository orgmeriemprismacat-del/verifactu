#!/usr/bin/env python3
"""C51 no-trigger staging: purely static, DB-free gate. Not a MySQL E2E."""
import hashlib
import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
SCRIPT = ROOT / "sif" / "scripts" / "c51-triggerless-structure-stage.php"
PROFILE = ROOT / "scripts" / "migration" / "4bd-2026-10-29" / "current_source_profile_c51.json"
MANIFEST = ROOT / "sif" / "src" / "Database" / "sif-baseline-check-contracts.json"

class C51TriggerlessStatic(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.code = SCRIPT.read_text(encoding="utf-8")
        cls.profile = json.loads(PROFILE.read_text(encoding="utf-8"))
        cls.catalogue = json.loads(MANIFEST.read_text(encoding="utf-8"))

    def test_php_lint(self):
        php = shutil.which("php")
        if php is None:
            self.skipTest("PHP CLI absent; not a lint PASS")
        result = subprocess.run([php, "-l", str(SCRIPT)], capture_output=True, text=True)
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)

    def test_canonical_sources_and_manifest(self):
        self.assertEqual(self.profile["profile"], "current91-c51")
        self.assertEqual(hashlib.sha256(PROFILE.read_bytes()).hexdigest(),
                         "e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302")
        sources = {k:v for k,v in self.profile["baseline_code_inputs"].items()
                   if k.startswith("sif/database/migrations/")}
        self.assertEqual(len(sources), 149)
        self.assertEqual(len(self.catalogue["checks"]), 53)
        for name, sha in sources.items():
            self.assertEqual(hashlib.sha256((ROOT/name).read_bytes()).hexdigest(), sha, name)

    def test_no_trigger_or_ledger_dml_statements(self):
        code = self.code
        for token in ("CREATE TRIGGER ", "DROP TRIGGER ", "INSERT INTO sif_schema_migration",
                      "UPDATE sif_dev.", "DELETE FROM sif_dev.", "TRUNCATE TABLE "):
            self.assertNotIn(token, code)
        self.assertIn("C51_STAGING_CONFIRM", code)
        self.assertIn("c51identity", code)
        self.assertIn("c51sources", code)
        self.assertIn("c51plan", code)
        self.assertIn("c51apply", code)
        self.assertIn("GET_LOCK", code)
        self.assertIn("sif:schema-migrate:", code)
        self.assertIn("expected", code)
        self.assertIn("canonical_migrations_complete'=>false", code)

    def test_dashboard_contract_count(self):
        block = self.code.split("function c51dashboard(): array {",1)[1].split("\nfunction c51check(",1)[0]
        self.assertEqual(block.count("['sif_"), 8)

    def test_readonly_default_and_explicit_apply(self):
        self.assertIn("$argv[1]??'plan'", self.code)
        self.assertIn("C51_TRIGGERLESS_PLAN_SHA256", self.code)
        self.assertIn("C51_TRIGGERLESS_WRITERS_QUIESCED", self.code)
        self.assertIn("C51_TRIGGERLESS_CONFIRM", self.code)

if __name__ == "__main__":
    unittest.main()
