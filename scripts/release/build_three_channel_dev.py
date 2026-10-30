#!/usr/bin/env python3
"""Build three independent, pinned DEV code ZIPs from reviewed channel builders.

Offline only; this does not transfer, activate, run SQL or connect to MySQL.
The source checkout MUST contain both #1409 and #1424 candidate code.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[2]
SHA40 = re.compile(r"^[0-9a-f]{40}$")
STAMP = (1980, 1, 1, 0, 0, 0)
CHANNELS = {
    "web": ("WEB_DEV", "web-dev/htdocs/", "web-dev.prisma.cat", "web-dev.zip"),
    "sif": ("SIF_DEV", "pay-dev/htdocs/", "pay-dev.prisma.cat", "sif-dev.zip"),
}


def no(message: str) -> None:
    raise ValueError("THREE_CHANNEL_NO_GO: " + message)


def digest(source: bytes | Path) -> str:
    h = hashlib.sha256()
    if isinstance(source, bytes):
        h.update(source)
    else:
        with source.open("rb") as stream:
            for piece in iter(lambda: stream.read(1024 * 1024), b""):
                h.update(piece)
    return h.hexdigest()


def run(args: list[str], timeout: int = 3600) -> str:
    p = subprocess.run(args, cwd=ROOT, capture_output=True, text=True, timeout=timeout,
                       check=False, env={**os.environ, "SIF_ENV": "development"})
    if p.returncode:
        no("command failed: " + Path(args[0]).name + " " + " ".join(args[1:3])
           + " (exit " + str(p.returncode) + "): " + (p.stderr or p.stdout)[-1000:])
    return p.stdout.strip()


def json_in(z: zipfile.ZipFile, name: str) -> dict:
    try:
        value = json.loads(z.read(name))
    except (KeyError, UnicodeError, ValueError) as e:
        no("missing or unreadable source metadata " + name + ": " + str(e))
    if not isinstance(value, dict):
        no("invalid object metadata " + name)
    return value


def code_members(source_zip: Path, commit: str) -> tuple[dict[str, list[dict]], str]:
    """Consume the already independently verified combined ZIP and exact FTPS ledger."""
    with zipfile.ZipFile(source_zip) as z:
        manifest = json_in(z, "manifest.json")
        plan = json_in(z, "inventory/transfer-plan.json")
        if (manifest.get("sourceCommit") != commit or plan.get("sourceCommit") != commit
            or manifest.get("readyToActivate") is not False
            or plan.get("deploymentAuthorized") is not False
            or plan.get("readyToActivate") is not False):
            no("combined source ZIP does not pin this inactive commit")
        records = plan.get("files")
        if not isinstance(records, list) or not records:
            no("empty or invalid host transfer inventory")
        names = set(z.namelist())
        per = {"web": [], "sif": []}
        seen: set[str] = set()
        for row in records:
            if not isinstance(row, dict):
                no("malformed FTPS row")
            name, sha, size = (row.get("sourceInBundle"), row.get("sha256"), row.get("bytes"))
            channel = next((k for k, (_, prefix, _, _) in CHANNELS.items()
                            if isinstance(name, str) and name.startswith(prefix)), None)
            if (channel is None or name not in names or name in seen
                or not isinstance(sha, str) or not re.fullmatch(r"[0-9a-f]{64}", sha)
                or type(size) is not int or size < 0 or z.getinfo(name).file_size != size
                or row.get("uploadAuthorized") is not False):
                no("invalid or unsafe host payload in transfer ledger: " + str(name))
            seen.add(name)
            per[channel].append(row)
        actual = {n for n in names if n.startswith(("web-dev/htdocs/", "pay-dev/htdocs/"))}
        if actual != seen or not per["web"] or not per["sif"]:
            no("combined ZIP contains undeclared/missing WEB or SIF deployable files")
    return per, digest(source_zip)


def write_split(source_zip: Path, archive: Path, records: list[dict], commit: str,
                channel: str, combined_sha: str) -> dict:
    label, prefix, host, _ = CHANNELS[channel]
    members = []
    for row in sorted(records, key=lambda x: x["sourceInBundle"]):
        name = row["sourceInBundle"]
        relative = name[len(prefix):]
        if (not relative or "\\" in relative or ":" in relative or "\0" in relative
            or any(x in ("", ".", "..") for x in relative.split("/"))):
            no("unsafe destination subpath")
        members.append({"sourceInOriginalBundle": name, "sourceInPackage": name,
                        "relativePathUnderPlannedHostStagingRoot": relative,
                        "sha256": row["sha256"], "bytes": row["bytes"],
                        "backupExistingFirst": True, "verifyRemoteBytesAfterCopy": True,
                        "uploadAuthorized": False})
    metadata = {"schemaVersion": 1, "scope": "THREE_CHANNEL_DEV_OFFLINE_CODE_ONLY",
                "channel": label, "sourceCommit": commit, "sourceCombinedZipSha256": combined_sha,
                "targetHost": host, "payloadPrefix": prefix,
                "hostDocumentRootConfirmed": channel == "sif",
                "deployableFiles": members, "readyToActivate": False,
                "deploymentAuthorized": False, "databaseMigrationAuthorized": False,
                "hostingValidated": False, "requiresOtherTwoPackagesAtSameCommit": True,
                "includesOfflineWebSql": False}
    raw = (json.dumps(metadata, ensure_ascii=False, indent=2, sort_keys=True) + "\n").encode("utf-8")
    with zipfile.ZipFile(source_zip) as original, zipfile.ZipFile(
        archive, "x", compression=zipfile.ZIP_DEFLATED, compresslevel=9,
        strict_timestamps=True, allowZip64=True
    ) as output:
        for name in sorted([*(r["sourceInPackage"] for r in members), "release-manifest.json"]):
            info = zipfile.ZipInfo(name, STAMP)
            info.create_system = 3
            info.external_attr = (stat.S_IFREG | 0o644) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            if name == "release-manifest.json":
                output.writestr(info, raw, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
                continue
            src = next(r for r in members if r["sourceInPackage"] == name)
            h = hashlib.sha256()
            with original.open(name) as reader, output.open(info, "w", force_zip64=True) as writer:
                total = 0
                for chunk in iter(lambda: reader.read(1024 * 1024), b""):
                    h.update(chunk)
                    total += len(chunk)
                    writer.write(chunk)
            if h.hexdigest() != src["sha256"] or total != src["bytes"]:
                no("source changed while splitting: " + name)
    (archive.parent / (archive.name + ".sha256")).write_text(
        digest(archive) + "  " + archive.name + "\n", encoding="ascii")
    return {"zip": archive.name, "sha256": digest(archive), "files": len(members),
            "channel": label, "payloadPrefix": prefix}


def verify_cross_dependencies(intra_zip: Path, source_zip: Path, commit: str) -> dict:
    with zipfile.ZipFile(intra_zip) as zi, zipfile.ZipFile(source_zip) as zs:
        release = json_in(zi, "release-manifest.json")
        if (release.get("sourceCommit") != commit
            or release.get("deploymentAuthorized") is not False
            or release.get("readyToActivate") is not False):
            no("INTRA overlay was not built from the same inactive source")
        pins = release.get("externalDependencyPins")
        if not isinstance(pins, list) or len(pins) != 8:
            no("INTRA cross-channel external pins missing")
        checked = []
        for item in pins:
            source, expected = item.get("source"), item.get("sha256")
            if not isinstance(source, str) or not isinstance(expected, str):
                no("invalid INTRA dependency")
            if source.startswith("web/ajax/"):
                dest = "web-dev/htdocs/" + source[len("web/"):]
            elif source.startswith("sif/public/api/"):
                dest = "pay-dev/htdocs/" + source[len("sif/"):]
            else:
                no("unsafe INTRA dependency source: " + source)
            if dest not in zs.namelist() or digest(zs.read(dest)) != expected:
                no("WEB/SIF code does not match INTRA pinned dependency: " + source)
            checked.append({"source": source, "targetInCodePackage": dest, "sha256": expected})
        if len({r["source"] for r in checked}) != 8:
            no("duplicate INTRA external dependency")
    return {"crossChannelDependencies": checked, "verified": True, "count": len(checked)}


def main() -> None:
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--output", required=True, help="new output directory; never overwritten")
    p.add_argument("--expect-source-commit", required=True, dest="expected")
    p.add_argument("--double-build", action="store_true")
    args = p.parse_args()
    output = Path(args.output).absolute()
    if not SHA40.fullmatch(args.expected):
        no("supply a reviewed full lowercase 40-character Git SHA")
    if output.exists() or output.is_symlink():
        no("refusing to overwrite an existing release directory")
    if output == ROOT or ROOT in output.parents:
        rel = output.relative_to(ROOT)
        if not rel.parts or rel.parts[0] != ".codex-temp":
            no("build output inside repository must be under ignored .codex-temp/")
    if (run(["git", "rev-parse", "HEAD"]) != args.expected
        or run(["git", "status", "--porcelain", "--untracked-files=all"])):
        no("source checkout is dirty or at the wrong commit")
    output.parent.mkdir(parents=True, exist_ok=True)
    stage = Path(tempfile.mkdtemp(prefix="." + output.name + ".building-", dir=output.parent))
    published = False
    try:
        web_pay_dir = stage / ".web-pay-source"
        intra_dir = stage / ".intra-source"
        node = os.getenv("NODE_BINARY", "node")
        py = sys.executable
        cmd = [node, str(ROOT / "sif/scripts/package-web-pay-ftps-dev.cjs"),
               "--output=" + str(web_pay_dir), "--expect-source-commit=" + args.expected]
        if args.double_build:
            cmd.append("--double-build")
        run(cmd)
        run([py, str(ROOT / "intranet/tests/verify-discount-validation-zip-no-db.py")])
        run([node, str(ROOT / "intranet/tests/uc116-secretaria-denied-copy-no-db.cjs")])
        run([py, str(ROOT / "intranet/scripts/build-discount-validation-dev.py"),
             "--output=" + str(intra_dir), "--expect-source-commit=" + args.expected])
        combined = web_pay_dir / "web-pay-dev.zip"
        original_intra = intra_dir / "intra-dev-discounts.zip"
        web_verify = json.loads(run([py, str(ROOT / "sif/scripts/verify-web-pay-ftp-zip.py"), str(combined)]))
        intra_verify = json.loads(run([py, str(ROOT / "intranet/scripts/verify-discount-validation-dev.py"),
                                       str(original_intra), "--expect-source-commit", args.expected]))
        if (web_verify.get("sourceCommit") != args.expected
            or intra_verify.get("sourceCommit") != args.expected or intra_verify.get("files") != 35):
            no("independent builders did not verify the shared commit")
        groups, combined_sha = code_members(combined, args.expected)
        compatibility = verify_cross_dependencies(original_intra, combined, args.expected)
        pkg = []
        for k in CHANNELS:
            arc = stage / CHANNELS[k][-1]
            pkg.append(write_split(combined, arc, groups[k], args.expected, k, combined_sha))
        copied_intra = stage / "intra-dev.zip"
        shutil.copyfile(original_intra, copied_intra)
        (stage / "intra-dev.zip.sha256").write_text(
            digest(copied_intra) + "  intra-dev.zip\n", encoding="ascii")
        pkg.append({"zip": "intra-dev.zip", "sha256": digest(copied_intra),
                    "files": 35, "channel": "INTRA_DEV", "payloadPrefix": "intra-dev/htdocs/"})
        index = {"schemaVersion": 1, "scope": "THREE_CHANNEL_DEV_OFFLINE_CODE_ONLY",
                 "sourceCommit": args.expected, "packages": pkg,
                 "combinedWebPaySourceSha256": combined_sha, "compatibility": compatibility,
                 "intraOverlayRequiresExistingLogin": True,
                 "fullIntranetIncluded": False, "webDocumentRootConfirmed": False,
                 "intranetDocumentRootConfirmed": False,
                 "intranetPublicBaseUrl": "https://intranet-pre.prisma.cat/intranet-dev/",
                 "intranetCookieIsolationVerified": False,
                 "deployableCodeValidatedOnHosting": False,
                 "databaseMigrationExecuted": False, "historicalUC011Included": False,
                 "deployAuthorized": False, "readyToActivate": False}
        index_bytes = (json.dumps(index, indent=2, sort_keys=True, ensure_ascii=False) + "\n").encode("utf-8")
        (stage / "release-index.json").write_bytes(index_bytes)
        (stage / "release-index.json.sha256").write_text(digest(index_bytes) + "  release-index.json\n", encoding="ascii")
        evidence = {"sourceCommit": args.expected, "webPayBuilder": "verified",
                    "intraBuilder": "verified", "crossChannelDependencyCount": 8,
                    "originalCombinedWebPayZipSha256": combined_sha,
                    "doubleBuildRequested": args.double_build,
                    "deploymentAuthorized": False, "migrationsExecuted": False,
                    "hostingValidated": False, "readyToActivate": False}
        (stage / "build-evidence.json").write_text(json.dumps(evidence, indent=2) + "\n", encoding="utf-8")
        shutil.rmtree(web_pay_dir)
        shutil.rmtree(intra_dir)
        result = json.loads(run([py, str(ROOT / "scripts/release/verify_three_channel_dev.py"),
                                 str(stage), "--expect-source-commit", args.expected]))
        if result.get("ok") is not True or result.get("packages") != 3:
            no("independent three-channel verifier rejected final artifacts")
        if (run(["git", "rev-parse", "HEAD"]) != args.expected
            or run(["git", "status", "--porcelain", "--untracked-files=all"])):
            no("checkout changed during the build")
        if output.exists():
            no("output appeared before atomic publication")
        stage.rename(output)
        published = True
        print(json.dumps({"ok": True, "output": str(output), "sourceCommit": args.expected,
                          "packages": pkg, "compatibleExternalDependencies": 8,
                          "readyToActivate": False}, indent=2))
    finally:
        if not published:
            shutil.rmtree(stage)


if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, RuntimeError, subprocess.TimeoutExpired,
            zipfile.BadZipFile, json.JSONDecodeError) as e:
        print(str(e), file=sys.stderr)
        sys.exit(1)
