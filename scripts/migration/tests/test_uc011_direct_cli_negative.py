#!/usr/bin/env python3
"""UC011 direct historical CLI negative gates using a copied production file.

Runs only scenarios that must refuse *before* ConnectionFactory/DB access.
All config is synthetic inside TemporaryDirectory, and no network or DB exists.
"""
from __future__ import annotations
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

REPO = Path(__file__).resolve().parents[3]
SOURCE = REPO / "sif/scripts/process-historical-invoice-migration.php"
ACK = "--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV"
GOOD_DSN = "mysql:host=localhost;dbname=sif_dev"


class DirectCliSafetyTest(unittest.TestCase):
    def setUp(self) -> None:
        self.php = shutil.which("php")
        if self.php is None:
            self.skipTest("php CLI unavailable")
        self.temp = tempfile.TemporaryDirectory(prefix="uc011-direct-cli-")
        self.addCleanup(self.temp.cleanup)
        root = Path(self.temp.name)
        script_dir = root / "sif" / "scripts"
        config_dir = root / "sif" / "config"
        src_dir = root / "sif" / "src"
        public_dir = root / "sif" / "public"
        for folder in (script_dir, config_dir, src_dir, public_dir):
            folder.mkdir(parents=True, exist_ok=True)
        self.script = script_dir / SOURCE.name
        shutil.copyfile(SOURCE, self.script)
        # Copy the real autoloader and the exact shared path guard: this
        # exercises the same pre-connection privacy check as production.
        shutil.copyfile(REPO / "sif/src/autoload.php", src_dir / "autoload.php")
        guard_dir = src_dir / "Service"
        guard_dir.mkdir()
        shutil.copyfile(
            REPO / "sif/src/Service/HistoricalInvoicePrivateInputGuard.php",
            guard_dir / "HistoricalInvoicePrivateInputGuard.php",
        )
        exception_dir = src_dir / "Exception"
        exception_dir.mkdir()
        shutil.copyfile(
            REPO / "sif/src/Exception/SifException.php",
            exception_dir / "SifException.php",
        )
        (config_dir / "sif.php").write_text(
            "<?php return ['env'=>getenv('UC011_MOCK_ENV') ?: 'local', "
            "'db'=>['dsn'=>getenv('UC011_MOCK_DSN') ?: 'mysql:dbname=factures']];\n",
            encoding="utf-8",
        )
        self.public_input = public_dir / "bad.json"
        self.public_input.write_text('{"synthetic":true}\n', encoding="utf-8")

    def refuse(self, env: str, dsn: str, argv: list[str], expected: str,
               expected_status: int | None = None) -> None:
        # An unexpected success or a missing refusal marker is a hard failure.
        command = [self.php, str(self.script), *argv]
        result = subprocess.run(
            command,
            env={**os.environ, "UC011_MOCK_ENV": env, "UC011_MOCK_DSN": dsn},
            capture_output=True,
            text=True,
            timeout=10,
            check=False,
        )
        combined = result.stdout + result.stderr
        self.assertNotEqual(result.returncode, 0, combined)
        self.assertIn(expected, combined)
        if expected_status is not None:
            self.assertIn(f'"status_code": {expected_status}', combined)
        self.assertNotIn("SQLSTATE", combined)
        self.assertNotIn("PDOException", combined)

    def test_production_env(self) -> None:
        self.refuse("production", GOOD_DSN, [ACK, "--payload-file=/tmp/uc011_missing.json"],
                    "UC011_WRITE_REQUIRES_EXPLICIT_SIF_DEV")

    def test_other_database(self) -> None:
        self.refuse("development", "mysql:host=localhost;dbname=factures",
                    [ACK, "--payload-file=/tmp/uc011_missing.json"],
                    "UC011_WRITE_REQUIRES_EXPLICIT_SIF_DEV")

    def test_missing_acknowledgement(self) -> None:
        self.refuse("development", GOOD_DSN, ["--payload-file=/tmp/uc011_missing.json"],
                    "UC011_EXPLICIT_DEV_CONFIRMATION_REQUIRED")

    def test_invalid_acknowledgement(self) -> None:
        self.refuse("development", GOOD_DSN,
                    ["--confirm=INVALID", "--payload-file=/tmp/uc011_missing.json"],
                    "UC011_EXPLICIT_DEV_CONFIRMATION_REQUIRED")

    def test_webroot_payload(self) -> None:
        self.refuse("development", GOOD_DSN,
                    [ACK, f"--payload-file={self.public_input}"],
                    "UC011_IMPORT_REJECTED")

    def test_duplicate_source_arguments(self) -> None:
        self.refuse("development", GOOD_DSN,
                    [ACK, "--payload-file=/tmp/one.json", "--payload-file=/tmp/two.json"],
                    "Usage:")

    def test_unrecognized_argument(self) -> None:
        self.refuse("development", GOOD_DSN,
                    [ACK, "--unknown-option=yes", "--payload-file=/tmp/one.json"],
                    "Usage:")

    def test_missing_private_file(self) -> None:
        self.refuse("development", GOOD_DSN,
                    [ACK, "--payload-file=/tmp/uc011_not_present_review.json"],
                    "UC011_IMPORT_REJECTED")

    def test_symlinked_private_file(self) -> None:
        private = Path(self.temp.name) / "external-private.json"
        private.write_text('{"test":true}\n', encoding="utf-8")
        alias = Path(self.temp.name) / "review-link.json"
        alias.symlink_to(private)
        self.refuse("development", GOOD_DSN,
                    [ACK, f"--payload-file={alias}"],
                    "UC011_IMPORT_REJECTED")

    def test_symlinked_parent_outside_checkout_is_rejected(self) -> None:
        # Neither the alias nor the real target belongs to the checkout.
        with tempfile.TemporaryDirectory(prefix="uc011-privacy-source-") as external:
            actual = Path(external) / "real"
            actual.mkdir()
            (actual / "reviewed.json").write_text('{"synthetic":true}', encoding="utf-8")
            alias = Path(external) / "parent-alias"
            alias.symlink_to(actual, target_is_directory=True)
            self.refuse("development", GOOD_DSN,
                        [ACK, f"--payload-file={alias / 'reviewed.json'}"],
                        "UC011_IMPORT_REJECTED", expected_status=422)

    def test_dotdot_source_is_rejected(self) -> None:
        with tempfile.TemporaryDirectory(prefix="uc011-privacy-source-") as external:
            file = Path(external) / "payload.json"
            file.write_text('{"synthetic":true}', encoding="utf-8")
            self.refuse("development", GOOD_DSN,
                        [ACK, f"--payload-file={external}/./payload.json"],
                        "UC011_IMPORT_REJECTED", expected_status=422)


if __name__ == "__main__":
    unittest.main()
