#!/usr/bin/env python3
"""UC-011: fail-closed manifest/flags before any database/config access.

Run: python3 -m unittest scripts/migration/tests/test_uc011_trial_manifest_guard.py
The tested PHP file is copied from the current checkout; synthetic paths/data only.
"""
from __future__ import annotations

import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

REPO = Path(__file__).resolve().parents[3]
SCRIPT = REPO / "sif/scripts/uc011-historical-dev-trial.php"
ACK = "--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV"


class UC011TrialManifestSafetyTest(unittest.TestCase):
    def setUp(self) -> None:
        self.php = shutil.which("php")
        if self.php is None:
            self.skipTest("PHP CLI is not installed")
        self.work = tempfile.TemporaryDirectory(prefix="uc011_trial_pkg_")
        self.private = tempfile.TemporaryDirectory(prefix="uc011_trial_private_")
        self.addCleanup(self.work.cleanup)
        self.addCleanup(self.private.cleanup)
        self.checkout = Path(self.work.name)
        self.private_root = Path(self.private.name)
        script_folder = self.checkout / "sif/scripts"
        src_folder = self.checkout / "sif/src"
        config_folder = self.checkout / "sif/config"
        for folder in (script_folder, src_folder, config_folder,
                       self.checkout / "sif/public"):
            folder.mkdir(parents=True, exist_ok=True)
        self.script = script_folder / SCRIPT.name
        shutil.copyfile(SCRIPT, self.script)
        shutil.copyfile(REPO / "sif/src/autoload.php", src_folder / "autoload.php")
        guard_dir = src_folder / "Service"
        guard_dir.mkdir()
        shutil.copyfile(
            REPO / "sif/src/Service/HistoricalInvoicePrivateInputGuard.php",
            guard_dir / "HistoricalInvoicePrivateInputGuard.php",
        )
        # Explicit sentinel distinguishes a private path that passes the
        # manifest gate from a refusal before configuration/DB.
        (config_folder / "sif.php").write_text(
            "<?php throw new RuntimeException('CONFIG_SENTINEL_BEFORE_DB');\n",
            encoding="utf-8",
        )
        self.private_file = self.private_root / "reviewed.json"
        self.private_file.write_text(
            '{"items":[{"legacy_id":9123,"evidence":{"reviewed":true}}]}',
            encoding="utf-8",
        )

    def run_trial(self, args: list[str], expected_code: str) -> None:
        result = subprocess.run(
            [self.php, str(self.script), *args],
            capture_output=True, text=True, timeout=10,
            env=os.environ.copy(), check=False,
        )
        combined = result.stdout + result.stderr
        self.assertNotEqual(result.returncode, 0, combined)
        self.assertIn(expected_code, combined, combined)
        self.assertNotIn("SQLSTATE", combined)
        self.assertNotIn("PDOException", combined)
        self.assertNotIn("reviewed\":true", combined)

    def test_valid_private_manifest_reaches_config_sentinel(self) -> None:
        self.run_trial([f"--manifest={self.private_file}"],
                       "CONFIG_SENTINEL_BEFORE_DB")

    def test_manifest_in_public_webroot_rejected(self) -> None:
        public = self.checkout / "sif/public/reviewed.json"
        public.write_text(self.private_file.read_text(), encoding="utf-8")
        self.run_trial([f"--manifest={public}"], "INVALID_PRIVATE_MANIFEST")

    def test_manifest_in_repository_root_rejected(self) -> None:
        in_repo = self.checkout / "reviewed.json"
        in_repo.write_text(self.private_file.read_text(), encoding="utf-8")
        self.run_trial([f"--manifest={in_repo}"], "INVALID_PRIVATE_MANIFEST")

    def test_link_to_private_manifest_rejected(self) -> None:
        alias = self.private_root / "manifest-symlink.json"
        alias.symlink_to(self.private_file)
        self.run_trial([f"--manifest={alias}"], "INVALID_PRIVATE_MANIFEST")

    def test_missing_manifest_rejected(self) -> None:
        self.run_trial([f"--manifest={self.private_root / 'missing.json'}"],
                       "INVALID_PRIVATE_MANIFEST")

    def test_oversized_manifest_rejected(self) -> None:
        huge = self.private_root / "huge.json"
        with huge.open("wb") as handle:
            handle.truncate(8 * 1024 * 1024 + 1)
        self.run_trial([f"--manifest={huge}"], "INVALID_PRIVATE_MANIFEST")

    def test_duplicate_manifest_rejected(self) -> None:
        self.run_trial([f"--manifest={self.private_file}",
                        f"--manifest={self.private_file}"], "DUPLICATE_MANIFEST")

    def test_duplicate_execute_flag_rejected(self) -> None:
        self.run_trial([f"--manifest={self.private_file}",
                        "--execute-dev", "--execute-dev"], "DUPLICATE_EXECUTION_FLAG")

    def test_duplicate_confirmation_rejected(self) -> None:
        self.run_trial([f"--manifest={self.private_file}", "--confirm=ONE",
                        "--confirm=TWO"], "DUPLICATE_CONFIRMATION")

    def test_execute_without_confirmation_rejected(self) -> None:
        self.run_trial([f"--manifest={self.private_file}", "--execute-dev"],
                       "EXPLICIT_DEV_CONFIRMATION_REQUIRED")

    def test_preview_with_confirmation_rejected(self) -> None:
        self.run_trial([f"--manifest={self.private_file}", ACK],
                       "CONFIRMATION_ONLY_FOR_EXECUTION")

    def test_symlinked_parent_manifest_rejected(self) -> None:
        private = self.private_root / "real"
        private.mkdir()
        reviewed = private / "reviewed.json"
        reviewed.write_text(self.private_file.read_text(), encoding="utf-8")
        alias = self.private_root / "parent-link"
        alias.symlink_to(private, target_is_directory=True)
        self.run_trial([f"--manifest={alias / 'reviewed.json'}"],
                       "INVALID_PRIVATE_MANIFEST")

    def test_dotdot_alias_manifest_rejected(self) -> None:
        self.run_trial([f"--manifest={self.private_root}/./reviewed.json"],
                       "INVALID_PRIVATE_MANIFEST")


if __name__ == "__main__":
    unittest.main()
