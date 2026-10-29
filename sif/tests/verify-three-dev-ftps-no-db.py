#!/usr/bin/env python3
"""Synthetic, offline regression tests for the 3-host DEV ZIP verifier."""
from __future__ import annotations

import copy
import hashlib
import importlib.util
import json
from pathlib import Path
import stat
import tempfile
import unittest
import zipfile

VERIFIER = Path(__file__).resolve().parents[1] / "scripts/verify-three-dev-ftps.py"
spec = importlib.util.spec_from_file_location("verify_three_dev_ftps", VERIFIER)
assert spec is not None and spec.loader is not None
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
COMMIT = "b" * 40


def sha(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def fixture(directory: Path):
    directories = {}
    mapping = {}
    for kind, (filename, host, prefix, confirmed) in module.HOSTS.items():
        names = set(module.MUST_EXIST[kind])
        if kind == "web":
            names.update({"htdocs/ajax/calcularPreu.php",
                          "htdocs/ajax/enviarInscripcio.php",
                          "htdocs/ajax/enviarImatgeCarnetInscripcio.php"})
        if kind == "pay":
            names.update({"htdocs/public/api/usoc/manage.php",
                          "htdocs/public/api/discount-evidence/manage.php",
                          "htdocs/public/api/discount-evidence/queue.php",
                          "htdocs/public/api/discount-sensitive/intake.php",
                          "htdocs/public/api/discount-sensitive/projection.php"})
        payload = {}
        rows = []
        for name in sorted(names):
            body = ("<?php // " + kind + name + "\n").encode()
            payload[name] = body
            relative = name[len("htdocs/"):]
            source = ("web/" + relative if kind == "web" else
                      "intranet/" + relative if kind == "intra" else
                      None if name in {"htdocs/private/config/.htaccess",
                                      "htdocs/private/checkout-release/release-manifest.json"}
                      else "sif/" + relative)
            row = {"path": name, "sourceInBundle": prefix + relative,
                   "source": source, "sha256": sha(body), "bytes": len(body)}
            rows.append(row)
            if source:
                mapping[source] = sha(body)
        directories[kind] = payload
        archive = directory / filename
        with zipfile.ZipFile(archive, "w", compression=zipfile.ZIP_DEFLATED) as z:
            for name, body in sorted(payload.items()):
                info = zipfile.ZipInfo(name, (1980, 1, 1, 0, 0, 0))
                info.create_system = 3
                info.external_attr = (stat.S_IFREG | 0o644) << 16
                info.compress_type = zipfile.ZIP_DEFLATED
                z.writestr(info, body)
        digest = sha(archive.read_bytes())
        (directory / (filename + ".sha256")).write_text(
            digest + "  " + filename + "\n", encoding="ascii")
        directories[kind] = payload
        directories[kind + "_rows"] = rows
        directories[kind + "_digest"] = digest
    pins = [{"source": source, "sha256": digest}
            for source, digest in mapping.items()
            if source.startswith(("web/ajax/", "sif/public/api/"))]
    assert len(pins) == 8
    release = {"schemaVersion": 1, "scope": "THREE_DEV_FTPS_CODE_ONLY",
               "sourceCommit": COMMIT, "deploymentAuthorized": False,
               "readyToActivate": False, "migrationExecutionAuthorized": False,
               "paymentActivationAuthorized": False, "hostingValidated": False,
               "intraExternalPins": pins, "packages": {}}
    for kind, (filename, host, _, confirmed) in module.HOSTS.items():
        release["packages"][kind] = {
            "archive": filename, "host": host,
            "remoteRootRelative": "htdocs",
            "documentRootPhysicallyConfirmed": confirmed,
            "deploymentAuthorized": False, "readyToActivate": False,
            "zipSha256": directories[kind + "_digest"],
            "files": directories[kind + "_rows"]
        }
    (directory / "inventory.json").write_text(json.dumps(release), encoding="utf-8")
    return release


class ThreeZipSafetyTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(prefix="prisma-three-zip-fixture-")
        self.path = Path(self.tmp.name)
        self.inventory = fixture(self.path)

    def tearDown(self):
        self.tmp.cleanup()

    def write_inventory(self):
        (self.path / "inventory.json").write_text(json.dumps(self.inventory), encoding="utf-8")

    def check_rejected(self):
        with self.assertRaises((ValueError, OSError, zipfile.BadZipFile)):
            module.verify(self.path, COMMIT)

    def test_original_three_zips_are_accepted(self):
        self.assertTrue(module.verify(self.path, COMMIT)["ok"])

    def test_incorrect_source_commit(self):
        self.check_rejected_wrong_commit()

    def check_rejected_wrong_commit(self):
        with self.assertRaises(ValueError):
            module.verify(self.path, "0" * 40)

    def test_modified_sidecar(self):
        (self.path / "web-dev.zip.sha256").write_text("0" * 64 +
            "  web-dev.zip\n", encoding="ascii")
        self.check_rejected()

    def test_missing_zip(self):
        (self.path / "sif-dev.zip").unlink()
        self.check_rejected()

    def test_host_redirected_in_inventory(self):
        self.inventory["packages"]["web"]["host"] = "www.prisma.cat"
        self.write_inventory()
        self.check_rejected()

    def test_intra_receives_wrong_web_pin(self):
        self.inventory["intraExternalPins"][0]["sha256"] = "f" * 64
        self.write_inventory()
        self.check_rejected()

    def test_intra_missing_entrypoint_from_inventory(self):
        files = self.inventory["packages"]["intra"]["files"]
        files.pop(0)
        self.write_inventory()
        self.check_rejected()

    def test_flags_activated_with_valid_zips(self):
        self.inventory["paymentActivationAuthorized"] = True
        self.write_inventory()
        self.check_rejected()

    def test_ftp_relative_destination_switched(self):
        self.inventory["packages"]["pay"]["files"][0]["sourceInBundle"] = (
            "web-dev/htdocs/public/api/redsys/callback.php")
        self.write_inventory()
        self.check_rejected()

    def test_incorrect_member_checksum_even_if_sidecar_unchanged(self):
        self.inventory["packages"]["web"]["files"][0]["sha256"] = "0" * 64
        self.write_inventory()
        self.check_rejected()


if __name__ == "__main__":
    unittest.main()
