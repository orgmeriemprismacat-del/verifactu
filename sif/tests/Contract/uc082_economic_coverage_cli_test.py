"""Offline-only contract for UC-082/053 economic scope assembly.

All input is synthetic. No MySQL, HMAC, HTTP, secrets, fiscal writes or host.
"""
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import unittest

CLI = Path(__file__).resolve().parents[2] / "scripts" / "inspect-uc082-economic-coverage.php"


def bundle():
    ids = ["101", "102"]
    scope_json = json.dumps(ids, separators=(",", ":"))
    scope_key = "development:INSCRIPCIO:" + hashlib.sha256(scope_json.encode()).hexdigest()
    scope_hash = hashlib.sha256(scope_key.encode()).hexdigest()
    run = {
        "status": "COMPLETED", "diagnostic_only": True,
        "financially_verified": False, "uc082_complete": False,
        "items": [{"DIFFERENCE_CODE": "ECONOMIC_SCOPE_NOT_VERIFIED", "RESOLUTION_STATUS": "PENDING"}],
        "summary": {
            "environment": "development", "rule_version": "UC082-IDENTITY-V2",
            "inventory_mode": "FULL", "coverage": "IDENTITY_ONLY",
            "financially_verified": False, "uc082_complete": False,
            "expected_items": 1, "scope_hash": scope_hash,
            "source_evidence": {
                "SIF": {"captured_at": "2026-10-18T08:00:00.123456+00:00", "scope_complete_as_declared": True},
                "WEB": {"captured_at": "2026-10-18T08:00:01.654321+00:00", "scope_complete_as_declared": True},
            },
        },
    }
    preview = {
        "read_only": True, "diagnostic_only": True, "writes_any_database": False,
        "cross_host_atomicity_verified": False, "financially_verified_globally": False,
        "uc082_complete": False, "status": "EVIDENCE_CONSISTENT",
        "code": "UC082_SHARED_EXACT_ORDERED_MATCH", "source_type": "GRUP", "idpag": 777,
        "read_started_at": "2026-10-18T09:00:00Z",
        "read_finished_at": "2026-10-18T09:00:01Z",
        "paid_total": "110.00", "reconciled_payments": 1,
        "enrollments": [
            {"id_insc": 101, "a_pagar": "80.00", "sif_paid": "80.00", "web_paid": "80.00", "pending": "0.00"},
            {"id_insc": 102, "a_pagar": "70.00", "sif_paid": "30.00", "web_paid": "30.00", "pending": "40.00"},
        ],
    }
    return {"run": run, "scope_ids": ids, "proofs": [preview]}


class Uc082EconomicCoverageCliContract(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.php = shutil.which("php")
        if cls.php is None or not CLI.is_file():
            raise RuntimeError("UC082 CLI and PHP are mandatory; missing dependency is not PASS")

    def invoke(self, data, extra=None):
        if not isinstance(data, str):
            data = json.dumps(data, separators=(",", ":"))
        return subprocess.run(
            [self.php, str(CLI)] + (extra or []), input=data,
            capture_output=True, encoding="utf-8", timeout=5, check=False,
        )

    def test_advisory_complete_never_returns_process_go(self):
        r = self.invoke(bundle())
        self.assertEqual(3, r.returncode)
        answer = json.loads(r.stdout)
        self.assertEqual("COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW", answer["status"])
        self.assertEqual("110.00", answer["claimed_paid_total"])
        for field in ("uc082_complete", "can_resolve_economic_sentinel", "proof_source_authenticated", "writes_any_database", "financially_verified_globally"):
            self.assertIs(False, answer[field])
        self.assertEqual("", r.stderr)

    def test_incomplete_scope_is_visible_review_not_success(self):
        data = bundle()
        data["proofs"][0]["enrollments"].pop()
        data["proofs"][0]["paid_total"] = "80.00"
        r = self.invoke(data)
        self.assertEqual(3, r.returncode)
        self.assertEqual("UC082_ECONOMIC_SCOPE_NOT_FULLY_COVERED", json.loads(r.stdout)["code"])

    def test_wrong_scope_hash_cannot_pass(self):
        data = bundle()
        data["run"]["summary"]["scope_hash"] = "0" * 64
        r = self.invoke(data)
        self.assertEqual(3, r.returncode)
        self.assertEqual("REVIEW_REQUIRED", json.loads(r.stdout)["status"])

    def test_old_preview_is_blocked(self):
        data = bundle()
        data["proofs"][0]["read_started_at"] = "2026-10-18T07:59:00Z"
        r = self.invoke(data)
        self.assertEqual("UC082_ECONOMIC_PROOF_NOT_POSTERIOR", json.loads(r.stdout)["code"])

    def test_extra_top_level_fields_are_rejected(self):
        data = bundle()
        data["actor_role"] = "ADMIN"
        r = self.invoke(data)
        self.assertEqual(2, r.returncode)
        self.assertEqual("", r.stdout)
        self.assertEqual("UC082_ECONOMIC_COVERAGE_INPUT_FAILED\n", r.stderr)

    def test_missing_fields_are_rejected(self):
        data = bundle()
        data.pop("proofs")
        self.assertEqual(2, self.invoke(data).returncode)

    def test_json_list_root_is_rejected(self):
        self.assertEqual(2, self.invoke([bundle()]).returncode)

    def test_invalid_json_is_rejected_without_echo(self):
        r = self.invoke('{"secret":"private-test-content",')
        self.assertEqual(2, r.returncode)
        self.assertNotIn("private-test-content", r.stdout + r.stderr)

    def test_empty_input_is_rejected(self):
        self.assertEqual(2, self.invoke("").returncode)

    def test_oversized_input_is_rejected(self):
        r = self.invoke("x" * 1_000_002)
        self.assertEqual(2, r.returncode)
        self.assertEqual("", r.stdout)

    def test_arguments_cannot_enable_mutation(self):
        r = self.invoke(bundle(), ["--apply"])
        self.assertEqual(2, r.returncode)
        self.assertEqual("", r.stdout)


if __name__ == "__main__":
    unittest.main(verbosity=2)
