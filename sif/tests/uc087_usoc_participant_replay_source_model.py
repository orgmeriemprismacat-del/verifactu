#!/usr/bin/env python3
"""USOC source/model checks only. Never executes PHP, Node, SQL or a DB."""

import argparse
import hashlib
import io
import json
from pathlib import Path
import re
import unittest


ROOT = Path(__file__).resolve().parents[2]
SOURCE = "sif/src/Service/UsocCommercialStager.php"
FIXTURE = "sif/tests/run-uc087-usoc-participant-replay-no-db.php"
SELF = "sif/tests/uc087_usoc_participant_replay_source_model.py"
DOCUMENT30 = "ABCDEFGHIJKLMNOPQRSTUVWXY12345"
CASES = [
    ("participant exact", "PARTICIPANT", "AB-CD", "AB-CD", True),
    ("participant exact30", "PARTICIPANT", DOCUMENT30, DOCUMENT30, True),
    ("participant input trim retained", "PARTICIPANT", "AB-CD", " AB-CD ", True),
    ("participant hyphen differs", "PARTICIPANT", "AB-CD", "ABCD", False),
    ("participant dot differs", "PARTICIPANT", "AB.CD", "ABCD", False),
    ("participant internal space differs", "PARTICIPANT", "AB CD", "ABCD", False),
    ("participant case differs", "PARTICIPANT", "abCD", "ABCD", False),
    ("participant reverse separator differs", "PARTICIPANT", "ABCD", "AB-CD", False),
    ("participant different value", "PARTICIPANT", "ABCD", "ABCE", False),
    ("payer canonical formatting retained", "PAYER", "12.345.678-Z", "12345678Z", True),
    ("payer canonical case retained", "PAYER", "12345678z", " 12345678Z ", True),
    ("payer different value still denied", "PAYER", "12345678Z", "87654321X", False),
]


def canonical(value):
    return re.sub(r"[\s.\-]+", "", value.strip()).upper()


def replay_model(role, stored, incoming):
    # Existing requiredString() trims before BOTH insert and replay comparison.
    incoming = incoming.strip()
    return stored == incoming if role == "PARTICIPANT" else canonical(stored) == canonical(incoming)


def method(code):
    return code.split("    private function ensureParty(", 1)[1].split("    private function ensureLine(", 1)[0]


def source_contract(code):
    body = method(code)
    expected = """$existingNif = (string) ($existing['NIF_CIF'] ?? '');
            $documentMatches = $role === 'PARTICIPANT'
                ? $existingNif === $nif
                : $this->canonicalNif($existingNif) === $this->canonicalNif($nif);
            if (!$documentMatches"""
    return expected in body


class UsocReplaySourceModel(unittest.TestCase):
    def test_role_comparison_matrix(self):
        for label, role, stored, incoming, expected in CASES:
            with self.subTest(case=label):
                self.assertEqual(replay_model(role, stored, incoming), expected)

    def test_regression_cases_would_have_been_accepted_by_old_comparison(self):
        folds = [case for case in CASES if case[0] in {
            "participant hyphen differs", "participant dot differs", "participant internal space differs",
            "participant case differs", "participant reverse separator differs"}]
        self.assertEqual(len(folds), 5)
        for label, role, stored, incoming, expected in folds:
            with self.subTest(case=label):
                self.assertTrue(canonical(stored) == canonical(incoming))
                self.assertFalse(replay_model(role, stored, incoming))

    def test_production_role_branch_is_exact(self):
        code = (ROOT / SOURCE).read_text(encoding="utf-8")
        self.assertTrue(source_contract(code))
        body = method(code)
        self.assertIn("$nif = $this->requiredString($party['nif'] ?? null, 'USOC party NIF');", body)
        self.assertIn("'nif_cif' => $nif,", body)
        self.assertEqual(body.count("canonicalNif("), 2)  # fiscal else branch only
        self.assertIn("throw SifException::conflict(", body)
        self.assertIn("USOC commercial party conflicts with authoritative payload", body)

    def test_source_contract_detects_role_regressions(self):
        code = (ROOT / SOURCE).read_text(encoding="utf-8")
        mutations = [
            code.replace("? $existingNif === $nif", "? $this->canonicalNif($existingNif) === $this->canonicalNif($nif)", 1),
            code.replace(": $this->canonicalNif($existingNif) === $this->canonicalNif($nif)", ": $existingNif === $nif", 1),
            code.replace("$role === 'PARTICIPANT'", "$role === 'PAYER'", 1),
        ]
        for mutated in mutations:
            self.assertFalse(source_contract(mutated))

    def test_keys_input_trim_and_other_snapshot_comparisons_are_preserved(self):
        code = (ROOT / SOURCE).read_text(encoding="utf-8")
        self.assertIn("'participant_key' => 'legacy-inscription:' . $inscriptionId", code)
        self.assertIn("'payer_key' => 'entity-nif-sha256:'", code)
        helper = code.split("    private function requiredString(", 1)[1].split("    private function ", 1)[0]
        self.assertIn("$value = trim((string) $value);", helper)
        self.assertIn("return $value;", helper)
        body = method(code)
        for field in ("NOM_RAO", "PRODUCT_CODE", "PRODUCT_EDITION", "LINE_AMOUNT"):
            self.assertIn("$existing['" + field + "']", body)
        self.assertNotIn("TIPUS_DOCUMENT", body)
        self.assertNotIn("PAIS_EMISSOR_DOCUMENT", body)

    def test_prepared_fixture_uses_real_method_and_write_tripwire(self):
        fixture = (ROOT / FIXTURE).read_text(encoding="utf-8")
        self.assertIn("new UsocCommercialStager(new UuidGenerator())", fixture)
        self.assertIn("new ReflectionMethod($stager, 'ensureParty')", fixture)
        self.assertIn("$ensureParty->invoke($stager, $db", fixture)
        self.assertIn("Unexpected SQL in read-only USOC replay fixture", fixture)
        self.assertIn("$db->writeAttempts !== 0", fixture)
        self.assertIn("$db->existing !== $existing", fixture)
        for label, *_ in CASES:
            self.assertIn(label, fixture)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--evidence", type=Path)
    args = parser.parse_args()
    output = io.StringIO()
    result = unittest.TextTestRunner(stream=output, verbosity=2).run(
        unittest.defaultTestLoader.loadTestsFromTestCase(UsocReplaySourceModel))
    print(output.getvalue(), end="")
    if args.evidence:
        evidence = {
            "scope": "source/Python model only; PHP fixture prepared, not executed",
            "tests_run": result.testsRun,
            "successful": result.wasSuccessful(),
            "failures": len(result.failures), "errors": len(result.errors),
            "model_cases": len(CASES), "negative_source_mutations": 3,
            "native_php_node_sql_db_http_ddl_executed": False,
            "sources": {path: hashlib.sha256((ROOT / path).read_bytes()).hexdigest()
                        for path in (SOURCE, FIXTURE, SELF)},
            "model_results": [{"case": label, "role": role, "accepted": replay_model(role, stored, incoming),
                               "expected": expected} for label, role, stored, incoming, expected in CASES],
            "output": output.getvalue(),
        }
        args.evidence.parent.mkdir(parents=True, exist_ok=True)
        args.evidence.write_text(json.dumps(evidence, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    raise SystemExit(0 if result.wasSuccessful() else 1)
