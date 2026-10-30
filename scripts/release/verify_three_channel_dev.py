#!/usr/bin/env python3
"""Independently audit the three code-channel ZIPs and their same-SHA pins.

Never deploys, contacts hosting, executes SQL or enables any operational gate.
"""
from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path
import re
import stat
import subprocess
import sys
import zipfile

ROOT = Path(__file__).resolve().parents[2]
SHA40 = re.compile(r"^[0-9a-f]{40}$")
SHA64 = re.compile(r"^[0-9a-f]{64}$")
STAMP = (1980, 1, 1, 0, 0, 0)
SLICES = {
    "web-dev.zip": ("WEB_DEV", "web-dev/htdocs/", "web-dev.prisma.cat", False),
    "sif-dev.zip": ("SIF_DEV", "pay-dev/htdocs/", "pay-dev.prisma.cat", True),
}
DELIVERABLES = {
    "web-dev.zip", "web-dev.zip.sha256", "sif-dev.zip", "sif-dev.zip.sha256",
    "intra-dev.zip", "intra-dev.zip.sha256", "release-index.json",
    "release-index.json.sha256", "build-evidence.json",
}


def fail(reason: str) -> None:
    raise ValueError("THREE_CHANNEL_VERIFY_NO_GO: " + reason)


def digest(data: bytes | Path) -> str:
    h = hashlib.sha256()
    if isinstance(data, bytes):
        h.update(data)
    else:
        with data.open("rb") as f:
            for block in iter(lambda: f.read(1024 * 1024), b""):
                h.update(block)
    return h.hexdigest()


def checked_sha(archive: Path) -> str:
    if not archive.is_file() or archive.is_symlink():
        fail("missing or linked archive " + archive.name)
    sidecar = archive.with_name(archive.name + ".sha256")
    if not sidecar.is_file() or sidecar.is_symlink():
        fail("missing or linked checksum " + archive.name)
    sha = digest(archive)
    if sidecar.read_text("ascii") != sha + "  " + archive.name + "\n":
        fail("wrong checksum " + archive.name)
    return sha


def safe(name: str) -> bool:
    return (isinstance(name, str) and bool(name) and not name.startswith("/")
            and "\\" not in name and ":" not in name and "\0" not in name
            and all(s not in ("", ".", "..") for s in name.split("/")))


def read_zip(z: zipfile.ZipFile, name: str) -> dict:
    try:
        parsed = json.loads(z.read(name))
    except (ValueError, UnicodeError, KeyError):
        fail("missing or invalid archive JSON " + name)
    if not isinstance(parsed, dict):
        fail("invalid JSON object " + name)
    return parsed


def check_entries(z: zipfile.ZipFile) -> list[str]:
    infos = z.infolist()
    names = [i.filename for i in infos]
    if (not names or names != sorted(names) or len(names) != len(set(names))
        or len(names) != len(set(name.casefold() for name in names))
        or any(not safe(n) for n in names)):
        fail("archive path order, safety or uniqueness")
    total = 0
    for info in infos:
        mode = info.external_attr >> 16
        total += info.file_size
        if (info.is_dir() or info.create_system != 3 or not stat.S_ISREG(mode)
            or mode & 0o777 != 0o644 or info.date_time != STAMP
            or info.compress_type != zipfile.ZIP_DEFLATED or info.flag_bits & 1
            or info.file_size > 512 * 1024 * 1024):
            fail("bad deterministic ZIP entry " + info.filename)
    if total > 10 * 1024**3:
        fail("archive uncompressed size over cap")
    return names


def verify_slice(archive: Path, expected_commit: str, original_sha: str) -> tuple[dict, dict[str, str]]:
    channel, prefix, host, physical = SLICES[archive.name]
    with zipfile.ZipFile(archive) as z:
        names = check_entries(z)
        m = read_zip(z, "release-manifest.json")
        if (m.get("schemaVersion") != 1 or m.get("scope") != "THREE_CHANNEL_DEV_OFFLINE_CODE_ONLY"
            or m.get("channel") != channel or m.get("sourceCommit") != expected_commit
            or m.get("sourceCombinedZipSha256") != original_sha
            or m.get("targetHost") != host or m.get("payloadPrefix") != prefix
            or m.get("hostDocumentRootConfirmed") is not physical
            or m.get("deploymentAuthorized") is not False
            or m.get("databaseMigrationAuthorized") is not False
            or m.get("readyToActivate") is not False
            or m.get("hostingValidated") is not False
            or m.get("requiresOtherTwoPackagesAtSameCommit") is not True
            or m.get("includesOfflineWebSql") is not False):
            fail("unsafe or incompatible split metadata " + channel)
        files = m.get("deployableFiles")
        if not isinstance(files, list) or not files:
            fail("split has no declared host files " + channel)
        rows = {}
        for row in files:
            if not isinstance(row, dict):
                fail("malformed release row")
            name, sha, size = (row.get("sourceInPackage"), row.get("sha256"), row.get("bytes"))
            if (not isinstance(name, str) or not name.startswith(prefix)
                or not safe(name) or name in rows or not isinstance(sha, str)
                or not SHA64.fullmatch(sha) or type(size) is not int or size < 0
                or row.get("sourceInOriginalBundle") != name
                or row.get("relativePathUnderPlannedHostStagingRoot") != name[len(prefix):]
                or row.get("backupExistingFirst") is not True
                or row.get("verifyRemoteBytesAfterCopy") is not True
                or row.get("uploadAuthorized") is not False):
                fail("invalid file destination or integrity row " + str(name))
            if name[len(prefix):].startswith(("/", ".env")):
                fail("unsafe remote path")
            if name not in names or z.getinfo(name).file_size != size:
                fail("split payload missing or wrong size")
            lowered = name.lower()
            if ("/original/" in lowered or "/codi-drive/" in lowered
                or "/.git/" in lowered or "/.env" in lowered
                or lowered.startswith("web-dev/htdocs/") and lowered.endswith((".sql", ".pem", ".key", ".p12", ".pfx"))
                or lowered.startswith("pay-dev/htdocs/public/") and lowered.endswith((".sql", ".pem", ".key", ".p12", ".pfx", ".ini", ".json"))):
                fail("sensitive or unintended deployable payload " + name)
            h = hashlib.sha256()
            with z.open(name) as stream:
                for part in iter(lambda: stream.read(1024 * 1024), b""):
                    h.update(part)
            if h.hexdigest() != sha:
                fail("altered split ZIP bytes " + name)
            rows[name] = sha
        if set(names) != set(rows) | {"release-manifest.json"}:
            fail("undeclared ZIP entry in " + channel)
    return m, rows


def verify_release(directory: Path, commit: str) -> dict:
    if not SHA40.fullmatch(commit):
        fail("invalid source commit")
    if not directory.is_dir() or directory.is_symlink():
        fail("missing/linked release directory")
    if {x.name for x in directory.iterdir()} != DELIVERABLES:
        fail("unexpected/missing deliverable outside exact three-code-package allowlist")
    index = json.loads((directory / "release-index.json").read_text("utf-8"))
    proof = json.loads((directory / "build-evidence.json").read_text("utf-8"))
    if (not isinstance(index, dict) or index.get("schemaVersion") != 1
        or index.get("scope") != "THREE_CHANNEL_DEV_OFFLINE_CODE_ONLY"
        or index.get("sourceCommit") != commit
        or index.get("readyToActivate") is not False
        or index.get("deployAuthorized") is not False
        or index.get("databaseMigrationExecuted") is not False
        or index.get("historicalUC011Included") is not False
        or index.get("fullIntranetIncluded") is not False
        or index.get("intraOverlayRequiresExistingLogin") is not True
        or index.get("webDocumentRootConfirmed") is not False
        or index.get("intranetDocumentRootConfirmed") is not False
        or index.get("intranetPublicBaseUrl") != "https://intranet-dev.prisma.cat/"
        or index.get("intranetCookieIsolationVerified") is not False
        or index.get("deployableCodeValidatedOnHosting") is not False
        or proof.get("sourceCommit") != commit
        or proof.get("deploymentAuthorized") is not False
        or proof.get("hostingValidated") is not False
        or proof.get("migrationsExecuted") is not False
        or proof.get("readyToActivate") is not False
        or proof.get("crossChannelDependencyCount") != 8):
        fail("release index or evidence is not pinned and NO-GO")
    index_side = directory / "release-index.json.sha256"
    if index_side.read_text("ascii") != digest(directory / "release-index.json") + "  release-index.json\n":
        fail("release index checksum mismatch")
    combined_sha = index.get("combinedWebPaySourceSha256")
    if not isinstance(combined_sha, str) or not SHA64.fullmatch(combined_sha):
        fail("combined source SHA is not valid")
    if proof.get("originalCombinedWebPayZipSha256") != combined_sha:
        fail("source evidence does not match release index")
    packages = index.get("packages")
    if (not isinstance(packages, list) or len(packages) != 3
        or set(p.get("zip") for p in packages if isinstance(p, dict))
           != {"web-dev.zip", "sif-dev.zip", "intra-dev.zip"}):
        fail("wrong package list")
    actual_rows = {p["zip"]: p for p in packages}
    host_hashes = {}
    for name in ("web-dev.zip", "sif-dev.zip"):
        file = directory / name
        archive_sha = checked_sha(file)
        m, hashes = verify_slice(file, commit, combined_sha)
        expected = {"zip": name, "sha256": archive_sha, "files": len(hashes),
                    "channel": m["channel"], "payloadPrefix": m["payloadPrefix"]}
        if actual_rows[name] != expected:
            fail("index does not match split archive " + name)
        host_hashes.update(hashes)
    intra_file = directory / "intra-dev.zip"
    intra_sha = checked_sha(intra_file)
    with zipfile.ZipFile(intra_file) as z:
        names = check_entries(z)
        intra = read_zip(z, "release-manifest.json")
        pins = intra.get("externalDependencyPins")
        if (intra.get("sourceCommit") != commit or intra.get("deploymentAuthorized") is not False
            or intra.get("readyToActivate") is not False
            or intra.get("requiresExistingAuthenticatedIntranet") is not True
            or intra.get("publicOrigin") != "https://intranet-dev.prisma.cat"
            or intra.get("applicationPath") != "/"
            or intra.get("preproductionOrigin") != "https://intranet-pre.prisma.cat"
            or intra.get("preproductionApplicationPath") != "/"
            or intra.get("expectedIntranetDatabase") != "intra_dev"
            or intra.get("cookieIsolationVerified") is not False
            or intra.get("requiredStandaloneLoginIncluded") is not False
            or not isinstance(pins, list) or len(pins) != 8
            or len([n for n in names if n.startswith("intra-dev/htdocs/")]) != 35):
            fail("invalid INTRA package data or scope")
    check = subprocess.run([sys.executable, str(ROOT / "intranet/scripts/verify-discount-validation-dev.py"),
                            str(intra_file), "--expect-source-commit", commit],
                           cwd=ROOT, capture_output=True, text=True, timeout=180)
    if check.returncode:
        fail("independent INTRA ZIP verifier failed " + check.stderr[-500:])
    if actual_rows["intra-dev.zip"] != {"zip": "intra-dev.zip", "sha256": intra_sha,
                                        "files": 35, "channel": "INTRA_DEV",
                                        "payloadPrefix": "intra-dev/htdocs/"}:
        fail("index does not match INTRA ZIP")
    compatible = []
    for pin in pins:
        if not isinstance(pin, dict):
            fail("malformed external pin")
        source, sha = pin.get("source"), pin.get("sha256")
        if not isinstance(source, str) or not isinstance(sha, str) or not SHA64.fullmatch(sha):
            fail("bad external pin")
        if source.startswith("web/ajax/"):
            target = "web-dev/htdocs/" + source[len("web/"):]
        elif source.startswith("sif/public/api/"):
            target = "pay-dev/htdocs/" + source[len("sif/"):]
        else:
            fail("wrong external pin source")
        if host_hashes.get(target) != sha:
            fail("INTRA depends on missing/different WEB/SIF deployable bytes: " + source)
        compatible.append({"source": source, "targetInCodePackage": target, "sha256": sha})
    if (len({x["source"] for x in compatible}) != 8
        or index.get("compatibility") != {"crossChannelDependencies": compatible,
                                            "verified": True, "count": 8}):
        fail("release index contains invalid cross-channel dependency attestation")
    return {"ok": True, "sourceCommit": commit, "packages": 3,
            "externalDependenciesVerified": 8, "readyToActivate": False,
            "scope": "OFFLINE_ONLY_NOT_DEPLOYMENT_APPROVAL"}


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("directory")
    p.add_argument("--expect-source-commit", required=True)
    a = p.parse_args()
    try:
        result = verify_release(Path(a.directory).absolute(), a.expect_source_commit)
    except (OSError, ValueError, KeyError, zipfile.BadZipFile, json.JSONDecodeError,
            subprocess.TimeoutExpired) as e:
        print(str(e), file=sys.stderr)
        return 1
    print(json.dumps(result, indent=2))
    return 0


if __name__ == "__main__":
    sys.exit(main())
