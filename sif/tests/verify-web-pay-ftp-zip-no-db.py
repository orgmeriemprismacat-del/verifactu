#!/usr/bin/env python3
"""Synthetic regression tests for offline WEB/PAY FTP ZIP verification.

No database, HTTP, FTPS, payment, fiscal record or activation.
"""
from __future__ import annotations

import hashlib
import json
from pathlib import Path
import stat
import subprocess
import sys
import tempfile
import zipfile

VERIFIER = Path(__file__).resolve().parents[1] / "scripts" / "verify-web-pay-ftp-zip.py"
COMMIT = "6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7"


def sha(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def fixture() -> dict[str, bytes]:
    files = {
        "web-dev/htdocs/index.php": b"<?php echo 'web';\n",
        "pay-dev/htdocs/public/index.php": b"<?php echo 'pay';\n",
        "LLEGIU-ABANS-DE-PUJAR.md": b"NO-GO\n",
        "INSTAL-LACIO-FTP.md": b"Offline\n",
        "inventory/routes.json": b"{}\n",
        "inventory/connections.json": b"{}\n",
        "inventory/migrations.json": b"[]\n",
        "inventory/physical-validation.json": b"{}\n",
        "dependency-report.json": b'{"code_dependencies_complete":true}\n',
        "sif-code-report.json": b'{"code_dependencies_complete":true}\n',
    }
    release = [
        {"source": "web/index.php", "destination": "web-dev/htdocs/index.php",
         "sha256": sha(files["web-dev/htdocs/index.php"])},
        {"source": "sif/public/index.php", "destination": "pay-dev/htdocs/public/index.php",
         "sha256": sha(files["pay-dev/htdocs/public/index.php"])}
    ]
    files["inventory/transfer-plan.json"] = (json.dumps({
        "sourceCommit": COMMIT, "deploymentAuthorized": False, "readyToActivate": False,
        "includesSqlExecution": False, "startsWorkers": False, "configuresFlags": False,
        "web": {"documentRoot": None, "documentRootPhysicallyConfirmed": False, "files": 1},
        "pay": {"documentRootPhysicallyConfirmed": True, "files": 1},
        "fileCount": 2,
        "files": [
            {"sourceInBundle": item["destination"], "sha256": item["sha256"],
             "host": "web-dev.prisma.cat" if item["destination"].startswith("web-dev/")
                     else "pay-dev.prisma.cat",
             "uploadAuthorized": False, "backupExistingFirst": True,
             "verifyRemoteBytesAfterCopy": True}
            for item in release
        ],
    }, sort_keys=True) + "\n").encode()
    files["manifest.json"] = (json.dumps({
        "environment": "development", "hosts": ["pay-dev.prisma.cat", "web-dev.prisma.cat"],
        "sourceCommit": COMMIT, "sourceWorkingTreeModified": False,
        "codeDependenciesComplete": True, "missingRuntimeDependencies": [],
        "readyToActivate": False, "files": release,
    }, sort_keys=True) + "\n").encode()
    files["bundle-integrity.json"] = (json.dumps({
        "sourceCommit": COMMIT, "readyToActivate": False,
        "files": [{"path": name, "sha256": sha(body)} for name, body in sorted(files.items())]
    }, sort_keys=True) + "\n").encode()
    return files


def package(directory: Path, payload: dict[str, bytes], *, order=None, mode=None, timestamp=None) -> Path:
    directory.mkdir(parents=True, exist_ok=True)
    archive = directory / "web-pay.zip"
    with zipfile.ZipFile(archive, "w", allowZip64=True) as zf:
        for name in order or sorted(payload):
            info = zipfile.ZipInfo(name, date_time=timestamp or (1980, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = (mode if mode is not None else stat.S_IFREG | 0o644) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            zf.writestr(info, payload[name])
    archive.with_name(archive.name + ".sha256").write_text(
        sha(archive.read_bytes()) + "  " + archive.name + "\n", encoding="ascii")
    return archive


def verify(archive: Path, expected_ok: bool, *args: str) -> None:
    result = subprocess.run([sys.executable, str(VERIFIER), str(archive), *args],
                            capture_output=True, text=True)
    if (result.returncode == 0) != expected_ok:
        raise AssertionError(f"expected_ok={expected_ok}; {result.stdout} {result.stderr}")


def main() -> None:
    count = 0
    with tempfile.TemporaryDirectory(prefix="prisma-ftp-zip-tests-") as temp:
        work = Path(temp)
        baseline = fixture()

        def case(name: str, body: dict[str, bytes], expected: bool, **kwargs) -> Path:
            nonlocal count
            archive = package(work / f"case-{count}", body, **kwargs)
            verify(archive, expected)
            count += 1
            return archive

        archive = case("valid ZIP", baseline, True)
        extracted = work / "extracted"
        verify(archive, True, "--extract-to", str(extracted))
        assert (extracted / "web-dev/htdocs/index.php").read_bytes() == baseline["web-dev/htdocs/index.php"]
        count += 1

        checksum = archive.with_name(archive.name + ".sha256")
        checksum.write_text("0" * 64 + "  " + archive.name + "\n", encoding="ascii")
        verify(archive, False)
        count += 1

        modified = dict(baseline)
        modified["web-dev/htdocs/index.php"] = b"<?php echo 'tampered';\n"
        case("tampered member, valid ZIP sidecar", modified, False)
        activation = dict(baseline)
        manifest = json.loads(activation["manifest.json"])
        manifest["readyToActivate"] = True
        activation["manifest.json"] = json.dumps(manifest).encode()
        case("activation true", activation, False)

        names = sorted(baseline)
        case("duplicate ZIP member", baseline, False, order=names + [names[-1]])
        case("unordered ZIP", baseline, False, order=list(reversed(names)))
        case("symlink ZIP member", baseline, False, mode=stat.S_IFLNK | 0o777)
        case("non-reproducible timestamp", baseline, False, timestamp=(2026, 10, 29, 0, 0, 0))
        traversed = dict(baseline)
        traversed["../escape.txt"] = b"outside"
        case("ZIP path traversal", traversed, False)
        assert not (work / "escape.txt").exists()
    print(json.dumps({"ok": True, "cases": count, "scope": "SYNTHETIC_NO_DB_NO_FTPS"}))


if __name__ == "__main__":
    main()
