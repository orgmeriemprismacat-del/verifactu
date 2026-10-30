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
        "php-syntax-report.json": (json.dumps({
            "ok": True, "php_syntax_complete": True, "checked_php": 2,
            "counts_by_host": {"web-dev": 1, "pay-dev": 1},
            "syntax_errors": [], "unsafe_files": [],
            "scope": "ALL_STAGED_PHP_PARSE_ONLY_NOT_APPLICATION_EXECUTION",
            "readyToActivate": False,
        }) + "\n").encode(),
    }
    release = [
        {"source": "web/index.php", "destination": "web-dev/htdocs/index.php",
         "sha256": sha(files["web-dev/htdocs/index.php"])},
        {"source": "sif/public/index.php", "destination": "pay-dev/htdocs/public/index.php",
         "sha256": sha(files["pay-dev/htdocs/public/index.php"])}
    ]
    # The ZIP extraction test re-runs the actual Node verifier. Include the
    # six generated private payloads and the canonical transfer ledger, not a
    # reduced mock that could never pass the real policy.
    generated = [
        *[f"pay-dev/htdocs/private/{name}/.htaccess"
          for name in ("config", "certificates", "documents", "logs", "aeat-evidence")],
        "pay-dev/htdocs/private/checkout-release/release-manifest.json",
    ]
    for name in generated:
        files[name] = (b"Require all denied\n" if name.endswith("/.htaccess")
                       else b"{}\n")
    transfer_rows = []
    staged = [(item["destination"], item["source"], item["sha256"],
               "VERSIONED_CODE_OR_PRIVATE_SQL") for item in release]
    staged += [(name, None, sha(files[name]),
                "GENERATED_PRIVATE_DENY_RULE" if name.endswith("/.htaccess")
                else "GENERATED_PRIVATE_RELEASE_LEDGER") for name in generated]
    for destination, source, checksum, kind in staged:
        is_web = destination.startswith("web-dev/htdocs/")
        subpath = destination[len("web-dev/htdocs/"):] if is_web else destination[len("pay-dev/htdocs/"):]
        transfer_rows.append({
            "host": "web-dev.prisma.cat" if is_web else "pay-dev.prisma.cat",
            "relativePathUnderHostStagingRoot": subpath,
            "sourceInBundle": destination, "sha256": checksum,
            "bytes": len(files[destination]), "kind": kind,
            "role": ("WEB_DOCUMENTROOT_REQUIRES_PHYSICAL_CONFIRMATION" if is_web
                     else "PAY_PUBLIC_DOCUMENTROOT" if subpath.startswith("public/")
                     else "PAY_PRIVATE_OUTSIDE_DOCUMENTROOT"),
            "uploadAuthorized": False, "backupExistingFirst": True,
            "verifyRemoteBytesAfterCopy": True, "source": source,
        })
    transfer_rows.sort(key=lambda row: row["sourceInBundle"])
    files["inventory/transfer-plan.json"] = (json.dumps({
        "scope": "LOCAL_FTPS_FILE_MAPPING_NO_REMOTE_CONNECTION",
        "sourceCommit": COMMIT, "deploymentAuthorized": False, "readyToActivate": False,
        "includesSqlExecution": False, "startsWorkers": False, "configuresFlags": False,
        "web": {"host": "web-dev.prisma.cat", "documentRoot": None,
                "documentRootPhysicallyConfirmed": False,
                "required": "Confirm actual WEB DocumentRoot before any transfer", "files": 1},
        "pay": {"host": "pay-dev.prisma.cat",
                "htdocsRoot": "/furanet/sites/pay-dev.prisma.cat/web/htdocs",
                "documentRoot": "/furanet/sites/pay-dev.prisma.cat/web/htdocs/public",
                "documentRootPhysicallyConfirmed": True, "files": 7},
        "neverTransfer": ["configuration/**", "inventory/**", "offline-migrations/**",
                          "runtime-secrets.ini", "*.pem", "*.key", "*.p12", "*.pfx",
                          "*.zip", "*.sha256"],
        "protectedRemoteData": ["private/documents/**", "private/logs/**",
                                "private/certificates/**", "private/config/runtime-secrets.ini"],
        "policy": "Back up existing managed paths, compare SHA, copy only listed paths, preserve unmanaged files and secrets, never remote-delete/sync, never activate from this plan",
        "fileCount": len(transfer_rows),
        "bytes": sum(row["bytes"] for row in transfer_rows),
        "files": transfer_rows,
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

        # Re-hash every modified member, so the archive and global checksum
        # remain self-consistent; the independent transfer policy MUST still fail.
        redirected = dict(baseline)
        redirected_plan = json.loads(redirected["inventory/transfer-plan.json"])
        redirected_plan["files"][-1]["relativePathUnderHostStagingRoot"] = "../production.php"
        redirected["inventory/transfer-plan.json"] = (json.dumps(redirected_plan) + "\n").encode()
        redirected["bundle-integrity.json"] = (json.dumps({
            "sourceCommit": COMMIT, "readyToActivate": False,
            "files": [{"path": name, "sha256": sha(body)}
                      for name, body in sorted(redirected.items())
                      if name != "bundle-integrity.json"]
        }) + "\n").encode()
        case("redirected transfer plan with recomputed hashes", redirected, False)

        allow = dict(baseline)
        allow["pay-dev/htdocs/private/config/.htaccess"] = b"Require all granted\n"
        allow["bundle-integrity.json"] = (json.dumps({
            "sourceCommit": COMMIT, "readyToActivate": False,
            "files": [{"path": name, "sha256": sha(body)}
                      for name, body in sorted(allow.items())
                      if name != "bundle-integrity.json"]
        }) + "\n").encode()
        case("private Apache deny changed with recomputed hashes", allow, False)
        # Adding a rogue file and resealing the complete integrity list must
        # still fail when the ZIP has no explicit destination/source authority.
        for name, payload, scenario in (
            ("inventory/forged-worker.php", b"<?php echo 'no';\n",
             "rogue hashed inventory script"),
            ("configuration/servidors-dev/hidden.txt", b"secret",
             "rogue hashed configuration"),
            ("offline-migrations/web/2026_10_29_000001_rogue.sql", b"SELECT 1;",
             "rogue offline SQL without catalog"),
        ):
            forged = dict(baseline)
            forged[name] = payload
            forged["bundle-integrity.json"] = (json.dumps({
                "sourceCommit": COMMIT, "readyToActivate": False,
                "files": [{"path": p, "sha256": sha(body)}
                          for p, body in sorted(forged.items())
                          if p != "bundle-integrity.json"]
            }) + "\n").encode()
            case(scenario, forged, False)

        lint_failed = dict(baseline)
        lint_report = json.loads(lint_failed["php-syntax-report.json"])
        lint_report["php_syntax_complete"] = False
        lint_failed["php-syntax-report.json"] = (json.dumps(lint_report) + "\n").encode()
        lint_failed["bundle-integrity.json"] = (json.dumps({
            "sourceCommit": COMMIT, "readyToActivate": False,
            "files": [{"path": name, "sha256": sha(body)}
                      for name, body in sorted(lint_failed.items())
                      if name != "bundle-integrity.json"]
        }) + "\n").encode()
        case("failed PHP lint even with new SHA hashes", lint_failed, False)

        # A fully rehashed report can lie about the number of parsed PHP files.
        # The verifier must recompute counts from the archive member paths.
        forged_coverage = dict(baseline)
        coverage = json.loads(forged_coverage["php-syntax-report.json"])
        coverage["checked_php"] = 4
        coverage["counts_by_host"] = {"web-dev": 2, "pay-dev": 2}
        forged_coverage["php-syntax-report.json"] = (json.dumps(coverage) + "\n").encode()
        forged_coverage["bundle-integrity.json"] = (json.dumps({
            "sourceCommit": COMMIT, "readyToActivate": False,
            "files": [{"path": name, "sha256": sha(body)}
                      for name, body in sorted(forged_coverage.items())
                      if name != "bundle-integrity.json"]
        }) + "\n").encode()
        case("forged PHP coverage with recomputed hashes", forged_coverage, False)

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
