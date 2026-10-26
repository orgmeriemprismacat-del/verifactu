"""Black-box contract for PR #926's offline CLI; no SQL, network or real data.

python sif/tests/Contract/uc082_cli_contract_test.py --target-root /path/to/checkout
The explicit target may be a separate checkout until #926 is integrated.
A passing result only covers the offline CLI, never UC-082 reconciliation.
"""

import argparse
import copy
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest


class CliContract(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.cli = TARGET / "sif/tools/uc082/inspect-run.php"
        if not cls.cli.is_file() or shutil.which(PHP) is None:
            raise RuntimeError("Target requires PR #926's CLI and PHP CLI")
        for name in ("RunIdentity.php", "inspect-run.php"):
            data = (cls.cli.parent / name).read_bytes()
            blob = hashlib.sha1(b"blob " + str(len(data)).encode() + b"\0" + data).hexdigest()
            print(f"TARGET {name} git_blob={blob}", flush=True)

    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="uc082-contract-")
        self.addCleanup(self.temp.cleanup)
        self.folder = Path(self.temp.name)
        self.manifest = {
            "scope_key": "DEV:INSCRIPCIO:synthetic",
            "rule_version": "UC082-DIAG-V1",
            "idempotency_key": "synthetic-run-1",
            "actor_id": "synthetic-actor",
            "correlation_id": "synthetic-request",
            "sources": {
                name: {"captured_at": "2026-10-15T10:00:00Z",
                       "cursor": name + ":synthetic", "scope_complete": True}
                for name in ("SIF", "WEB")
            },
        }
        self.paths = [self.folder / name for name in ("manifest.json", "sif.json", "web.json")]
        self.paths[1].write_text('{"synthetic_secret_marker":"SIF_RECORD"}')
        self.paths[2].write_text('{"synthetic_secret_marker":"WEB_RECORD"}')

    def call(self, manifest=None, previous=None):
        self.paths[0].write_text(json.dumps(self.manifest if manifest is None else manifest))
        args = list(self.paths)
        if previous is not None:
            p = self.folder / "previous.json"
            p.write_text(json.dumps(previous))
            args.append(p)
        before = {p.name: p.read_bytes() for p in self.folder.iterdir()}
        result = subprocess.run([PHP, str(self.cli), *map(str, args)],
                                capture_output=True, text=True, timeout=10)
        self.assertEqual(before, {p.name: p.read_bytes() for p in self.folder.iterdir()},
                         "Offline inspection must not modify/create input artifacts")
        return result

    def diagnostic(self, result, status):
        self.assertEqual(result.returncode, 3, result.stderr)
        self.assertEqual(result.stderr, "")
        data = json.loads(result.stdout)
        self.assertEqual(data["status"], status)
        self.assertIs(data["diagnostic_only"], True)
        self.assertIs(data["read_only"], True)
        for field in ("cross_host_atomicity_verified", "source_completeness_verified",
                      "persisted_run_or_items", "can_resolve_items", "uc082_complete"):
            self.assertIs(data[field], False, field)
        return data

    def invalid(self, result):
        self.assertEqual(result.returncode, 2)
        self.assertEqual(result.stdout, "")
        self.assertEqual(result.stderr, "UC082_INVALID_OR_INCOMPLETE_INPUT\n")

    def test_nominal_does_not_claim_go_or_disclose_snapshot_records(self):
        result = self.call()
        self.diagnostic(result, "NEW_INPUT_CANDIDATE")
        for marker in ("synthetic_secret_marker", "SIF_RECORD", "WEB_RECORD",
                       "synthetic-actor", "synthetic-run-1", str(self.folder)):
            self.assertNotIn(marker, result.stdout + result.stderr)

    def test_replay_is_only_a_candidate(self):
        previous = self.diagnostic(self.call(), "NEW_INPUT_CANDIDATE")
        self.diagnostic(self.call(previous=previous), "SAME_INPUT_REPLAY_CANDIDATE")

    def test_changed_content_same_key_is_conflict(self):
        previous = self.diagnostic(self.call(), "NEW_INPUT_CANDIDATE")
        self.paths[1].write_text('{"different":true}')
        result = self.call(previous=previous)
        self.assertEqual(result.returncode, 1)
        self.assertEqual(json.loads(result.stdout)["status"], "CONFLICT_DIFFERENT_INPUT_SAME_KEY")

    def test_incomplete_source_does_not_claim_complete(self):
        for name in ("SIF", "WEB"):
            with self.subTest(source=name):
                manifest = copy.deepcopy(self.manifest)
                manifest["sources"][name]["scope_complete"] = False
                self.diagnostic(self.call(manifest), "INCOMPLETE_SOURCE_SCOPE")

    def test_different_capture_instants_are_exposed(self):
        self.manifest["sources"]["WEB"]["captured_at"] = "2026-10-15T10:01:00Z"
        data = self.diagnostic(self.call(), "NEW_INPUT_CANDIDATE")
        self.assertIs(data["capture_times_differ"], True)

    def test_empty_and_oversized_snapshot_rejected(self):
        for size in (0, 5_000_001):
            with self.subTest(bytes=size):
                self.paths[1].write_bytes(b"x" * size)
                self.invalid(self.call())

    def test_symlink_snapshot_rejected(self):
        real = self.folder / "actual.json"
        self.paths[1].rename(real)
        self.paths[1].symlink_to(real)
        self.invalid(self.call())

    def test_missing_source_metadata_rejected(self):
        del self.manifest["sources"]["WEB"]
        self.invalid(self.call())

    def test_non_boolean_completeness_rejected(self):
        for value in (1, "true", None):
            with self.subTest(value=value):
                self.manifest["sources"]["SIF"]["scope_complete"] = value
                self.invalid(self.call())

    def test_invalid_previous_metadata_rejected(self):
        for previous in ({}, {"input_hash": "x", "idempotency_key_sha256": "y"}, 1):
            with self.subTest(previous=previous):
                self.invalid(self.call(previous=previous))

    def test_timestamp_without_timezone_or_impossible_date_rejected(self):
        for value in ("2026-10-15T10:00:00", "2026-02-30T10:00:00Z"):
            with self.subTest(timestamp=value):
                self.manifest["sources"]["SIF"]["captured_at"] = value
                self.invalid(self.call())

    def test_submicrosecond_metadata_must_not_alias_a_replay(self):
        # #926 accepts arbitrary fractional precision but PHP truncates to six
        # places. Either reject unsupported precision or retain it in identity.
        self.manifest["sources"]["SIF"]["captured_at"] = "2026-10-15T10:00:00.1234561Z"
        first = self.call()
        if first.returncode == 2:
            self.invalid(first)
            return
        previous = self.diagnostic(first, "NEW_INPUT_CANDIDATE")
        self.manifest["sources"]["SIF"]["captured_at"] = "2026-10-15T10:00:00.1234562Z"
        second = self.call(previous=previous)
        self.assertIn(second.returncode, (1, 2),
                      "Different accepted capture metadata was silently truncated into replay")
        if second.returncode == 1:
            self.assertEqual(json.loads(second.stdout)["status"], "CONFLICT_DIFFERENT_INPUT_SAME_KEY")
        else:
            self.invalid(second)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--target-root", required=True, type=Path)
    parser.add_argument("--php", default="php")
    options, remaining = parser.parse_known_args()
    TARGET = options.target_root.resolve()
    PHP = options.php
    unittest.main(argv=[__file__, *remaining], verbosity=2)
